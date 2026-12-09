<?php

declare(strict_types=1);

/**
 * m4p_customerverify
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/M4pCustomerVerifyAccountTypes.php';

class M4p_CustomerVerify extends Module
{
    public const CFG_ENABLED = 'M4P_CV_ENABLED';
    public const CFG_ADMIN_EMAIL = 'M4P_CV_ADMIN_EMAIL';
    public const CFG_BUSINESS_ONLY = 'M4P_CV_BUSINESS_ONLY';
    public const CFG_GROUP = 'M4P_CV_GROUP';
    public const CFG_GROUP_ONLY = 'M4P_CV_GROUP_ONLY';
    public const CFG_KEEP_ACTIVE = 'M4P_CV_KEEP_ACTIVE';
    public const FIELD_ACCOUNT_TYPE = 'account_type';
    public const FIELD_COMPANY = 'company';
    public const FIELD_TAX_NUMBER = 'siret';
    public const NOTICE_REQUEST = 'request';
    public const NOTICE_PRICE_LIST = 'price_list';
    public const NOTICE_PRIVATE = 'private';
    public const ADMIN_CONTROLLER = 'AdminM4pCustomerVerify';

    /** Name of the back office menu entry per language ISO code. */
    public const TAB_NAMES = ['en' => 'Accounts to approve', 'pl' => 'Konta do akceptacji'];

    /** @var array<int, bool> customer id => account was inactive before the update being saved */
    private $wasInactive = [];

    /** @var array<string, FormField> company and tax number fields of the registration form being built */
    private $companyFields = [];

    public function __construct()
    {
        $this->name = 'm4p_customerverify';
        $this->tab = 'administration';
        $this->version = '2.0.1';
        $this->author = 'Modules4Presta';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '1.7.6.0', 'max' => _PS_VERSION_];
        $this->tabs = [
            [
                'class_name' => self::ADMIN_CONTROLLER,
                'parent_class_name' => 'AdminParentCustomer',
                'name' => self::TAB_NAMES,
                'visible' => true,
            ],
        ];

        parent::__construct();

        $this->displayName = $this->trans('Customer account verification', [], 'Modules.M4pcustomerverify.Admin');
        $this->description = $this->trans('Keeps new accounts inactive until an administrator approves them, and tells both sides by e-mail.', [], 'Modules.M4pcustomerverify.Admin');
    }

    public function install(): bool
    {
        Configuration::updateValue(self::CFG_ENABLED, 1);
        Configuration::updateValue(self::CFG_ADMIN_EMAIL, '');
        Configuration::updateValue(self::CFG_BUSINESS_ONLY, 1);
        Configuration::updateValue(self::CFG_GROUP, 0);
        Configuration::updateValue(self::CFG_GROUP_ONLY, 1);
        Configuration::updateValue(self::CFG_KEEP_ACTIVE, 0);

        return parent::install()
            && $this->syncTabNames()
            && M4pCustomerVerifyAccountTypes::installSettings()
            && $this->installDb()
            && $this->registerHook('actionCustomerAccountAdd')
            && $this->registerHook('actionObjectCustomerUpdateBefore')
            && $this->registerHook('actionObjectCustomerUpdateAfter')
            && $this->registerHook('additionalCustomerFormFields')
            && $this->registerHook('validateCustomerFormFields')
            && $this->registerHook('actionFrontControllerSetMedia');
    }

    /**
     * Names the back office menu entry in every installed language: Polish for Polish, English for the others.
     */
    public function syncTabNames(): bool
    {
        $idTab = (int) Tab::getIdFromClassName(self::ADMIN_CONTROLLER);
        if (!$idTab) {
            return true;
        }
        $tab = new Tab($idTab);
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = self::TAB_NAMES[$language['iso_code']] ?? self::TAB_NAMES['en'];
        }

        return (bool) $tab->save();
    }

    public function uninstall(): bool
    {
        Configuration::deleteByName(self::CFG_ENABLED);
        Configuration::deleteByName(self::CFG_ADMIN_EMAIL);
        Configuration::deleteByName(self::CFG_BUSINESS_ONLY);
        Configuration::deleteByName(self::CFG_GROUP);
        Configuration::deleteByName(self::CFG_GROUP_ONLY);
        Configuration::deleteByName(self::CFG_KEEP_ACTIVE);
        M4pCustomerVerifyAccountTypes::deleteSettings();

        return $this->uninstallDb() && parent::uninstall();
    }

    protected function installDb(): bool
    {
        return (bool) Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'm4p_pending_verification` (
                `id_customer` INT UNSIGNED NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_customer`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;'
        ) && $this->installNoticeTable();
    }

    public function installNoticeTable(): bool
    {
        return (bool) Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'm4p_customerverify_notice` (
                `id_customer` INT UNSIGNED NOT NULL,
                `notice` VARCHAR(32) NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_customer`, `notice`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;'
        );
    }

    protected function uninstallDb(): bool
    {
        return (bool) Db::getInstance()->execute(
            'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'm4p_pending_verification`, `' . _DB_PREFIX_ . 'm4p_customerverify_notice`'
        );
    }

    private function isVerificationEnabled(): bool
    {
        return (bool) Configuration::get(self::CFG_ENABLED);
    }

    private function isBusinessOnly(): bool
    {
        return (bool) Configuration::get(self::CFG_BUSINESS_ONLY);
    }

    private function keepsAccountActive(): bool
    {
        return (bool) Configuration::get(self::CFG_KEEP_ACTIVE);
    }

    /**
     * The account type choice is offered on the registration form when only company accounts are verified.
     */
    private function offersAccountTypes(): bool
    {
        return $this->isVerificationEnabled() && $this->isBusinessOnly();
    }

    private function onRegistration(): bool
    {
        $controller = $this->context->controller;

        return $controller instanceof FrontController && ($controller->php_self ?? '') === 'registration';
    }

    private function currentAccountType(): string
    {
        return M4pCustomerVerifyAccountTypes::current($this->context, (string) Tools::getValue(self::FIELD_ACCOUNT_TYPE));
    }

    /**
     * Adds the account type choice to the registration form only; checkout and the identity page keep their forms.
     * Company name and tax number are required for a company account. With PS_B2B_ENABLE the core form has them
     * already, otherwise the module adds them, so they are never doubled.
     *
     * @param array{fields: FormField[]} $params
     *
     * @return FormField[]
     */
    public function hookAdditionalCustomerFormFields(array $params): array
    {
        if (!$this->offersAccountTypes() || !$this->onRegistration()) {
            return [];
        }

        $type = $this->currentAccountType();
        $idLang = (int) $this->context->language->id;
        $choice = (new FormField())
            ->setName(self::FIELD_ACCOUNT_TYPE)
            ->setValue($type)
            ->setLabel(M4pCustomerVerifyAccountTypes::text('LEGEND', $idLang));
        $offered = M4pCustomerVerifyAccountTypes::offered();
        if (count($offered) > 1) {
            $choice->setType('radio-buttons')->setRequired(true);
            foreach (M4pCustomerVerifyAccountTypes::texts($idLang) as $value => $texts) {
                $choice->addAvailableValue($value, $texts['title']);
            }
        } else {
            $choice->setType('hidden');
        }
        $fields = [$choice];

        $coreFields = $params['fields'] ?? [];
        $this->companyFields = [];
        foreach ([self::FIELD_COMPANY => 255, self::FIELD_TAX_NUMBER => 32] as $name => $maxLength) {
            $field = $coreFields[$name] ?? null;
            if (!$field instanceof FormField) {
                $field = (new FormField())->setName($name)->setType('text')->setMaxLength($maxLength)->setLabel(
                    $name === self::FIELD_COMPANY
                        ? $this->trans('Company name', [], 'Modules.M4pcustomerverify.Shop')
                        : $this->trans('NIP or EU VAT number', [], 'Modules.M4pcustomerverify.Shop')
                );
                $fields[] = $field;
            }
            $field->setRequired($type === M4pCustomerVerifyAccountTypes::COMPANY);
            if (method_exists($field, 'setAttr')) {
                $field->setAttr(['data-required-message' => $name === self::FIELD_COMPANY
                    ? $this->trans('Enter the company name', [], 'Modules.M4pcustomerverify.Shop')
                    : $this->trans('Enter the company NIP', [], 'Modules.M4pcustomerverify.Shop'), ]);
            }
            $this->companyFields[$name] = $field;
        }

        return $fields;
    }

    /**
     * Checks the company fields of a company account: allowed characters of the name, the tax number (a Polish NIP by its
     * checksum and, when enabled, in GUS; an EU VAT number in VIES). A private account drops them. Empty fields are
     * reported by the core as required fields. The core passes only the module's own fields, so the core company fields
     * are the ones kept while the form was built.
     *
     * @param array{fields: FormField[]} $params
     *
     * @return FormField[]
     */
    public function hookValidateCustomerFormFields(array $params): array
    {
        $own = [];
        foreach ($params['fields'] ?? [] as $field) {
            if ($field instanceof FormField) {
                $own[$field->getName()] = $field;
            }
        }
        $choice = $own[self::FIELD_ACCOUNT_TYPE] ?? null;
        if (!$choice || !isset($this->companyFields[self::FIELD_COMPANY], $this->companyFields[self::FIELD_TAX_NUMBER])) {
            return $params['fields'] ?? [];
        }
        if (!in_array((string) $choice->getValue(), M4pCustomerVerifyAccountTypes::offered(), true)) {
            $choice->addError($this->trans('Choose who the account is for', [], 'Modules.M4pcustomerverify.Shop'));
        }

        $company = $this->companyFields[self::FIELD_COMPANY];
        $taxNumber = $this->companyFields[self::FIELD_TAX_NUMBER];
        if ($this->currentAccountType() !== M4pCustomerVerifyAccountTypes::COMPANY) {
            $company->setValue('');
            $taxNumber->setValue('');

            return $params['fields'];
        }

        $name = trim((string) $company->getValue());
        $company->setValue($name);
        if ($name !== '' && !Validate::isGenericName($name)) {
            $company->addError($this->trans('The company name contains characters that are not allowed.', [], 'Modules.M4pcustomerverify.Shop'));
        }

        $number = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $taxNumber->getValue()));
        if ($number === '') {
            return $params['fields'];
        }
        $error = $this->taxNumberError($number);
        if ($error !== '') {
            $taxNumber->addError($error);
        } else {
            $taxNumber->setValue(preg_match('/^PL(\d{10})$/', $number, $match) ? $match[1] : $number);
        }

        return $params['fields'];
    }

    /**
     * @return string error for the customer, '' when the number is accepted
     */
    private function taxNumberError(string $number): string
    {
        if (preg_match('/^(PL)?\d+$/', $number)) {
            $nip = (string) preg_replace('/^PL/', '', $number);
            if (!self::isValidNip($nip)) {
                return $this->trans('This NIP is invalid – check the digits', [], 'Modules.M4pcustomerverify.Shop');
            }

            return $this->gusStatus($nip) === 'not_found'
                ? $this->trans('We did not find a company with this NIP in GUS. Check the number', [], 'Modules.M4pcustomerverify.Shop')
                : '';
        }
        if (!preg_match('/^([A-Z]{2})[A-Z0-9]{2,13}$/', $number, $match)) {
            return $this->trans('Enter a 10-digit NIP or an EU VAT number with the country code, e.g. DE123456789.', [], 'Modules.M4pcustomerverify.Shop');
        }

        $viesCheck = _PS_MODULE_DIR_ . 'm4p_viesintegration/classes/M4pViesCheck.php';
        if (!Module::isEnabled('m4p_viesintegration') || !is_file($viesCheck)) {
            return '';
        }
        require_once $viesCheck;
        if (!in_array($match[1], M4pViesCheck::EU_PREFIXES, true)) {
            return '';
        }

        return M4pViesCheck::check($number) === M4pViesCheck::INVALID
            ? $this->trans('VIES does not confirm this EU VAT number. Check it and try again.', [], 'Modules.M4pcustomerverify.Shop')
            : '';
    }

    /**
     * @return string|null lookup status of m4p_getfromgus ('found', 'not_found'…), null when the check is off,
     *                     the module is disabled or it does not search the production register
     */
    private function gusStatus(string $nip): ?string
    {
        $lookup = _PS_MODULE_DIR_ . 'm4p_getfromgus/classes/M4pGetFromGusLookup.php';
        if (!Configuration::get(M4pCustomerVerifyAccountTypes::CFG_GUS_CHECK) || !Module::isEnabled('m4p_getfromgus') || !is_file($lookup)) {
            return null;
        }
        require_once $lookup;
        if (!M4pGetFromGusLookup::searchesRealCompanies()) {
            return null;
        }

        return M4pGetFromGusLookup::find($nip)['status'];
    }

    /**
     * Polish NIP: ten digits, the last one is the weighted checksum of the first nine.
     */
    public static function isValidNip(string $nip): bool
    {
        if (!preg_match('/^\d{10}$/', $nip)) {
            return false;
        }
        $sum = 0;
        foreach ([6, 5, 7, 2, 3, 4, 5, 6, 7] as $i => $weight) {
            $sum += $weight * (int) $nip[$i];
        }

        return $sum % 11 !== 10 && $sum % 11 === (int) $nip[9];
    }

    public function hookActionCustomerAccountAdd(array $params): void
    {
        if (!$this->isVerificationEnabled() || empty($params['newCustomer'])) {
            return;
        }

        /** @var Customer $customer */
        $customer = $params['newCustomer'];
        if ($customer->is_guest) {
            return;
        }

        if ($this->isBusinessOnly()) {
            if (!$this->offersAccountTypes() || !$this->onRegistration()) {
                return;
            }
            if ($this->currentAccountType() !== M4pCustomerVerifyAccountTypes::COMPANY) {
                $customer->company = '';
                $customer->siret = '';
                M4pCustomerVerifyAccountTypes::assignGroup($customer, (int) Configuration::get(M4pCustomerVerifyAccountTypes::CFG_PRIVATE_GROUP));
                $this->addNotice((int) $customer->id, self::NOTICE_PRIVATE);

                return;
            }
            $customer->id_gender = 0;
            M4pCustomerVerifyAccountTypes::assignGroup($customer, (int) Configuration::get(M4pCustomerVerifyAccountTypes::CFG_COMPANY_GROUP));
        }

        if (!$this->keepsAccountActive()) {
            $customer->active = false;
            $customer->update();
        }

        Db::getInstance()->execute(
            'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'm4p_pending_verification` (`id_customer`, `date_add`)
            VALUES (' . (int) $customer->id . ', NOW())'
        );

        $this->notifyAdmin($customer);

        if ($this->keepsAccountActive()) {
            $this->addNotice((int) $customer->id, self::NOTICE_REQUEST);
            $this->redirectToHome();

            return;
        }

        if (Validate::isLoadedObject($this->context->customer) && (int) $this->context->customer->id === (int) $customer->id) {
            $this->context->customer->logout();
        }

        // The home page is publicly cached by LiteSpeed, so the notice goes to the uncached login page.
        $controller = $this->context->controller;
        if ($controller instanceof FrontController && !$controller->ajax) {
            $controller->info[] = $this->trans(
                'Your account has been registered and is waiting for an administrator to approve it. You will get an e-mail with a link to sign in once it is active.',
                [],
                'Modules.M4pcustomerverify.Shop'
            );
            $controller->redirectWithNotifications($this->context->link->getPageLink('authentication', true));
        }
    }

    /**
     * Sends the customer, still signed in, from the registration page to the home page, where the notice script shows
     * the request notice. Checkout keeps its own flow.
     */
    private function redirectToHome(): void
    {
        $controller = $this->context->controller;
        if (!$controller instanceof FrontController || $controller->ajax || ($controller->php_self ?? '') !== 'registration') {
            return;
        }

        Tools::redirect($this->context->link->getPageLink('index', true));
    }

    /**
     * Home page script that asks for the signed-in customer's notices; the page itself stays cacheable.
     */
    public function hookActionFrontControllerSetMedia(): void
    {
        if ($this->offersAccountTypes() && $this->onRegistration()) {
            $this->registerAccountTypeAssets();

            return;
        }
        if (!$this->isVerificationEnabled() || ($this->context->controller->php_self ?? '') !== 'index') {
            return;
        }

        Media::addJsDef(['m4pCvNoticeUrl' => $this->context->link->getModuleLink($this->name, 'notice', [], true)]);
        $this->context->controller->registerJavascript(
            'm4p-cv-notice',
            'modules/' . $this->name . '/views/js/notice.js',
            ['position' => 'bottom', 'priority' => 200, 'attributes' => 'defer', 'version' => (string) filemtime(__DIR__ . '/views/js/notice.js')]
        );
    }

    /**
     * Registration script that shows the fields of the chosen type, and the texts of each type for the theme
     * (Smarty $m4p_account_type and JS m4pAccountType).
     */
    private function registerAccountTypeAssets(): void
    {
        $this->context->controller->registerJavascript(
            'm4p-cv-registration',
            'modules/' . $this->name . '/views/js/registration.js',
            ['position' => 'bottom', 'priority' => 190, 'attributes' => 'defer', 'version' => (string) filemtime(__DIR__ . '/views/js/registration.js')]
        );
        $state = [
            'field' => self::FIELD_ACCOUNT_TYPE,
            'current' => $this->currentAccountType(),
            'legend' => M4pCustomerVerifyAccountTypes::text('LEGEND', (int) $this->context->language->id),
            'types' => M4pCustomerVerifyAccountTypes::texts((int) $this->context->language->id),
        ];
        Media::addJsDef(['m4pAccountType' => $state]);
        $this->context->smarty->assign('m4p_account_type', $state);
    }

    private function addNotice(int $idCustomer, string $notice): void
    {
        Db::getInstance()->execute(
            'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'm4p_customerverify_notice` (`id_customer`, `notice`, `date_add`)
            VALUES (' . $idCustomer . ', \'' . pSQL($notice) . '\', NOW())'
        );
    }

    private function removeNotice(int $idCustomer, string $notice): void
    {
        Db::getInstance()->delete('m4p_customerverify_notice', '`id_customer` = ' . $idCustomer . ' AND `notice` = \'' . pSQL($notice) . '\'');
    }

    /**
     * Returns the customer's notices (title and sentence set in the back office) and removes them, so each one is shown once.
     *
     * @return array<int, array{title: string, text: string}>
     */
    public function takeNotices(int $idCustomer): array
    {
        $codes = array_column(Db::getInstance()->executeS(
            'SELECT `notice` FROM `' . _DB_PREFIX_ . 'm4p_customerverify_notice` WHERE `id_customer` = ' . $idCustomer . ' ORDER BY `date_add`'
        ) ?: [], 'notice');
        if (!$codes) {
            return [];
        }
        Db::getInstance()->delete('m4p_customerverify_notice', '`id_customer` = ' . $idCustomer);

        $suffixes = [self::NOTICE_REQUEST => 'REQUEST', self::NOTICE_PRICE_LIST => 'APPROVED', self::NOTICE_PRIVATE => 'PRIVATE'];
        $customer = new Customer($idCustomer);
        $notices = [];
        foreach ($codes as $code) {
            if (isset($suffixes[$code])) {
                $notices[] = M4pCustomerVerifyAccountTypes::notice($suffixes[$code], $customer, (int) $this->context->language->id);
            }
        }

        return $notices;
    }

    public function hookActionObjectCustomerUpdateBefore(array $params): void
    {
        $customer = $params['object'] ?? null;
        if (!$customer instanceof Customer || !(int) $customer->id) {
            return;
        }
        $this->keepCompanyIdentity($customer);
        if (!$this->isPending((int) $customer->id)) {
            return;
        }

        $this->wasInactive[(int) $customer->id] = !(bool) Db::getInstance()->getValue(
            'SELECT `active` FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . (int) $customer->id
        );
    }

    /**
     * A company account keeps its name and tax ID when it is saved in the shop (account details, checkout): only the back
     * office changes them, so the values come back from the database whatever the form sent.
     */
    private function keepCompanyIdentity(Customer $customer): void
    {
        if (!$this->context->controller instanceof FrontController) {
            return;
        }
        $stored = Db::getInstance()->getRow(
            'SELECT `company`, `siret` FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . (int) $customer->id
        );
        if (!$stored || (trim((string) $stored['company']) === '' && trim((string) $stored['siret']) === '')) {
            return;
        }
        $customer->company = (string) $stored['company'];
        $customer->siret = (string) $stored['siret'];
    }

    /**
     * Switching "Enable" on for a pending account in Customers counts as approval; other edits of a pending account do not.
     */
    public function hookActionObjectCustomerUpdateAfter(array $params): void
    {
        $customer = $params['object'] ?? null;
        if (!$customer instanceof Customer || !Validate::isLoadedObject($customer)) {
            return;
        }

        $wasInactive = $this->wasInactive[(int) $customer->id] ?? false;
        unset($this->wasInactive[(int) $customer->id]);
        if (!$wasInactive || !(int) $customer->active || !$this->isPending((int) $customer->id)) {
            return;
        }

        $this->completeApproval($customer, true, (int) Configuration::get(self::CFG_GROUP));
    }

    /**
     * Assigns the group (0 keeps the current ones), queues the home page notice and mails the customer: "activated" for a held
     * account, "price list updated" when the group changed, otherwise "approved".
     */
    private function completeApproval(Customer $customer, bool $wasActivated, int $idGroup): void
    {
        $this->removePending((int) $customer->id);
        $this->removeNotice((int) $customer->id, self::NOTICE_REQUEST);

        $groupChanged = $this->assignGroup($customer, $idGroup);
        if ($groupChanged) {
            $this->addNotice((int) $customer->id, self::NOTICE_PRICE_LIST);
        }

        if ($wasActivated) {
            $this->sendCustomerMail($customer, 'account_activated', $this->trans('Your account has been activated', [], 'Modules.M4pcustomerverify.Admin'));
        } elseif ($groupChanged) {
            $this->sendCustomerMail($customer, 'price_list_updated', $this->trans('The price list of your account has been updated', [], 'Modules.M4pcustomerverify.Admin'));
        } else {
            $this->sendCustomerMail($customer, 'account_approved', $this->trans('Your company account has been approved', [], 'Modules.M4pcustomerverify.Admin'));
        }
    }

    private function assignGroup(Customer $customer, int $idGroup): bool
    {
        if (!$idGroup || !Validate::isLoadedObject(new Group($idGroup))) {
            return false;
        }

        if (Configuration::get(self::CFG_GROUP_ONLY)) {
            $customer->updateGroup([$idGroup]);
        } else {
            $customer->addGroups([$idGroup]);
        }
        // A direct update keeps Customer::update() from re-syncing groups from the admin form.
        Db::getInstance()->update('customer', ['id_default_group' => $idGroup], 'id_customer = ' . (int) $customer->id);
        $customer->id_default_group = $idGroup;

        return true;
    }

    public function isPending(int $idCustomer): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'm4p_pending_verification` WHERE `id_customer` = ' . $idCustomer
        );
    }

    private function removePending(int $idCustomer): void
    {
        Db::getInstance()->delete('m4p_pending_verification', '`id_customer` = ' . $idCustomer);
    }

    /**
     * Approves a pending account: activates it when it was held, assigns the group and mails the customer.
     *
     * @param int $idGroup group chosen in the queue, 0 keeps the current groups
     */
    public function approve(Customer $customer, int $idGroup): bool
    {
        if ($idGroup && !array_key_exists($idGroup, $this->getApprovalGroups())) {
            return false;
        }

        $wasActivated = !(int) $customer->active;
        if ($wasActivated) {
            // Removed first, so the update hook does not approve the account a second time.
            $this->removePending((int) $customer->id);
            $customer->active = true;
            if (!$customer->update()) {
                return false;
            }
        }

        $this->completeApproval($customer, $wasActivated, $idGroup);

        return true;
    }

    /**
     * Rejects the company request: the account is activated as a regular retail account and the customer is told by e-mail.
     */
    public function reject(Customer $customer): bool
    {
        $this->removePending((int) $customer->id);
        $this->removeNotice((int) $customer->id, self::NOTICE_REQUEST);
        if (!(int) $customer->active) {
            $customer->active = true;
            if (!$customer->update()) {
                return false;
            }
        }

        $this->sendCustomerMail($customer, 'account_rejected', $this->trans('Your company account request', [], 'Modules.M4pcustomerverify.Admin'));

        return true;
    }

    /**
     * Groups an approved account can get: all except the visitor and guest groups.
     *
     * @return array<int, string> group id => name
     */
    public function getApprovalGroups(): array
    {
        $excluded = [(int) Configuration::get('PS_UNIDENTIFIED_GROUP'), (int) Configuration::get('PS_GUEST_GROUP')];
        $groups = [];
        foreach (Group::getGroups((int) $this->context->language->id) as $group) {
            if (!in_array((int) $group['id_group'], $excluded, true)) {
                $groups[(int) $group['id_group']] = (string) $group['name'];
            }
        }

        return $groups;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPendingAccounts(): array
    {
        return Db::getInstance()->executeS(
            'SELECT c.`id_customer`, c.`firstname`, c.`lastname`, c.`email`, c.`company`, c.`siret`, p.`date_add`
            FROM `' . _DB_PREFIX_ . 'm4p_pending_verification` p
            INNER JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = p.`id_customer`
            WHERE c.`deleted` = 0
            ORDER BY p.`date_add` ASC'
        ) ?: [];
    }

    private function notifyAdmin(Customer $customer): void
    {
        $to = (string) Configuration::get(self::CFG_ADMIN_EMAIL);
        if (!Validate::isEmail($to)) {
            $to = (string) Configuration::get('PS_SHOP_EMAIL');
        }
        if (!Validate::isEmail($to)) {
            return;
        }

        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $shopName = (string) Configuration::get('PS_SHOP_NAME');

        Mail::Send(
            $idLang,
            'new_account_verify',
            $this->trans('A new account is waiting for approval', [], 'Modules.M4pcustomerverify.Admin') . ' - ' . $shopName,
            [
                '{firstname}' => $customer->firstname,
                '{lastname}' => $customer->lastname,
                '{email}' => $customer->email,
                '{company}' => $customer->company ?: '-',
                '{tax_number}' => $customer->siret ?: '-',
                '{id_customer}' => (int) $customer->id,
                '{shop_name}' => $shopName,
            ],
            $to,
            null,
            null,
            null,
            null,
            null,
            dirname(__FILE__) . '/mails/',
            false,
            (int) $this->context->shop->id
        );
    }

    private function sendCustomerMail(Customer $customer, string $template, string $subject): void
    {
        if (!Validate::isEmail($customer->email)) {
            return;
        }

        $idLang = (int) ($customer->id_lang ?: Configuration::get('PS_LANG_DEFAULT'));
        $shopName = (string) Configuration::get('PS_SHOP_NAME');

        Mail::Send(
            $idLang,
            $template,
            $subject . ' - ' . $shopName,
            [
                '{firstname}' => $customer->firstname,
                '{lastname}' => $customer->lastname,
                '{email}' => $customer->email,
                '{login_url}' => $this->context->link->getPageLink('authentication', true),
                '{shop_name}' => $shopName,
            ],
            $customer->email,
            $customer->firstname . ' ' . $customer->lastname,
            null,
            null,
            null,
            null,
            dirname(__FILE__) . '/mails/',
            false,
            (int) $this->context->shop->id
        );
    }

    public function getContent(): string
    {
        $output = '';

        if (Tools::isSubmit('submitM4pCv')) {
            $email = trim((string) Tools::getValue(self::CFG_ADMIN_EMAIL));
            $groupIds = array_keys($this->getApprovalGroups());
            $registrationGroups = [
                (int) Tools::getValue(M4pCustomerVerifyAccountTypes::CFG_COMPANY_GROUP),
                (int) Tools::getValue(M4pCustomerVerifyAccountTypes::CFG_PRIVATE_GROUP),
            ];
            if ($email !== '' && !Validate::isEmail($email)) {
                $output .= $this->displayError($this->trans('That e-mail address is not valid, so nothing was saved.', [], 'Modules.M4pcustomerverify.Admin'));
            } elseif (array_diff(array_filter($registrationGroups), $groupIds)) {
                $output .= $this->displayError($this->trans('Choose the registration groups from the list.', [], 'Modules.M4pcustomerverify.Admin'));
            } else {
                $this->saveAccountTypeSettings();
                Configuration::updateValue(self::CFG_ENABLED, (int) (bool) Tools::getValue(self::CFG_ENABLED));
                Configuration::updateValue(self::CFG_BUSINESS_ONLY, (int) (bool) Tools::getValue(self::CFG_BUSINESS_ONLY));
                Configuration::updateValue(self::CFG_GROUP, (int) Tools::getValue(self::CFG_GROUP));
                Configuration::updateValue(self::CFG_GROUP_ONLY, (int) (bool) Tools::getValue(self::CFG_GROUP_ONLY));
                Configuration::updateValue(self::CFG_KEEP_ACTIVE, (int) (bool) Tools::getValue(self::CFG_KEEP_ACTIVE));
                Configuration::updateValue(self::CFG_ADMIN_EMAIL, $email);
                $output .= $this->displayConfirmation($this->trans('Settings updated.', [], 'Modules.M4pcustomerverify.Admin'));
            }
        }

        $adminEmail = (string) Configuration::get(self::CFG_ADMIN_EMAIL);
        $effective = Validate::isEmail($adminEmail) ? $adminEmail : (string) Configuration::get('PS_SHOP_EMAIL');
        $switchValues = [
            ['id' => 'on', 'value' => 1, 'label' => $this->trans('Yes', [], 'Modules.M4pcustomerverify.Admin')],
            ['id' => 'off', 'value' => 0, 'label' => $this->trans('No', [], 'Modules.M4pcustomerverify.Admin')],
        ];
        $groups = array_merge(
            [['id_group' => 0, 'name' => $this->trans('Do not change the group', [], 'Modules.M4pcustomerverify.Admin')]],
            Group::getGroups((int) $this->context->language->id)
        );

        $fields_form = [
            'form' => [
                'legend' => ['title' => $this->trans('Verification settings', [], 'Modules.M4pcustomerverify.Admin'), 'icon' => 'icon-cogs'],
                'description' => $this->trans(
                    'Accounts waiting for approval are listed in Customers > Accounts to approve.',
                    [],
                    'Modules.M4pcustomerverify.Admin'
                ),
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->trans('Company account verification', [], 'Modules.M4pcustomerverify.Admin'),
                        'name' => self::CFG_ENABLED,
                        'is_bool' => true,
                        'values' => $switchValues,
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->trans('Only company accounts', [], 'Modules.M4pcustomerverify.Admin'),
                        'name' => self::CFG_BUSINESS_ONLY,
                        'is_bool' => true,
                        'values' => $switchValues,
                        'desc' => $this->trans(
                            'Adds the account type choice with company name and tax number to the registration form and holds only company accounts. Off holds every new account.',
                            [],
                            'Modules.M4pcustomerverify.Admin'
                        ),
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->trans('Account active before approval', [], 'Modules.M4pcustomerverify.Admin'),
                        'name' => self::CFG_KEEP_ACTIVE,
                        'is_bool' => true,
                        'values' => $switchValues,
                        'desc' => $this->trans(
                            'On: the customer can sign in and shop right after registering, with the group of a company account until approval. Approval only changes the group. Off: the account stays inactive until approved.',
                            [],
                            'Modules.M4pcustomerverify.Admin'
                        ),
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->trans('Group after approval', [], 'Modules.M4pcustomerverify.Admin'),
                        'name' => self::CFG_GROUP,
                        'options' => ['query' => $groups, 'id' => 'id_group', 'name' => 'name'],
                        'desc' => $this->trans(
                            'Added to the customer and set as the default group when the account is approved.',
                            [],
                            'Modules.M4pcustomerverify.Admin'
                        ),
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->trans('Only the group after approval', [], 'Modules.M4pcustomerverify.Admin'),
                        'name' => self::CFG_GROUP_ONLY,
                        'is_bool' => true,
                        'values' => $switchValues,
                        'desc' => $this->trans(
                            'On: the approved account keeps only this group, so its prices and any full-page cache follow it. Off: the group is added next to the ones the account already has.',
                            [],
                            'Modules.M4pcustomerverify.Admin'
                        ),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->trans('Notification e-mail', [], 'Modules.M4pcustomerverify.Admin'),
                        'name' => self::CFG_ADMIN_EMAIL,
                        'desc' => $this->trans(
                            'Where the notice about an account waiting for approval is sent. Empty means the shop e-mail. Notices currently go to %email%.',
                            ['%email%' => $effective],
                            'Modules.M4pcustomerverify.Admin'
                        ),
                    ],
                ],
                'submit' => ['title' => $this->trans('Save', [], 'Modules.M4pcustomerverify.Admin'), 'name' => 'submitM4pCv'],
            ],
        ];

        $helper = new HelperForm();
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->languages = $this->context->controller->getLanguages();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitM4pCv';
        $helper->fields_value = [
            self::CFG_ENABLED => (int) Configuration::get(self::CFG_ENABLED),
            self::CFG_BUSINESS_ONLY => (int) Configuration::get(self::CFG_BUSINESS_ONLY),
            self::CFG_GROUP => (int) Configuration::get(self::CFG_GROUP),
            self::CFG_GROUP_ONLY => (int) Configuration::get(self::CFG_GROUP_ONLY),
            self::CFG_KEEP_ACTIVE => (int) Configuration::get(self::CFG_KEEP_ACTIVE),
            self::CFG_ADMIN_EMAIL => (string) Configuration::get(self::CFG_ADMIN_EMAIL),
        ];
        foreach (M4pCustomerVerifyAccountTypes::settingKeys() as $key) {
            $helper->fields_value[$key] = Configuration::get($key);
        }
        foreach (array_keys(M4pCustomerVerifyAccountTypes::textDefaults()) as $suffix) {
            $key = M4pCustomerVerifyAccountTypes::textKey($suffix);
            foreach (Language::getLanguages(false) as $lang) {
                $helper->fields_value[$key][(int) $lang['id_lang']] = Configuration::get($key, (int) $lang['id_lang']);
            }
        }

        return $output . $helper->generateForm([$fields_form, $this->accountTypeForm($switchValues), $this->accountTypeTextsForm()]);
    }

    private function saveAccountTypeSettings(): void
    {
        $types = (string) Tools::getValue(M4pCustomerVerifyAccountTypes::CFG_TYPES);
        $default = (string) Tools::getValue(M4pCustomerVerifyAccountTypes::CFG_DEFAULT);
        $single = [M4pCustomerVerifyAccountTypes::COMPANY, M4pCustomerVerifyAccountTypes::PRIVATE];
        Configuration::updateValue(M4pCustomerVerifyAccountTypes::CFG_TYPES, in_array($types, $single, true) ? $types : M4pCustomerVerifyAccountTypes::BOTH);
        Configuration::updateValue(M4pCustomerVerifyAccountTypes::CFG_DEFAULT, in_array($default, $single, true) ? $default : M4pCustomerVerifyAccountTypes::BY_SHOP);
        Configuration::updateValue(M4pCustomerVerifyAccountTypes::CFG_COMPANY_GROUP, (int) Tools::getValue(M4pCustomerVerifyAccountTypes::CFG_COMPANY_GROUP));
        Configuration::updateValue(M4pCustomerVerifyAccountTypes::CFG_PRIVATE_GROUP, (int) Tools::getValue(M4pCustomerVerifyAccountTypes::CFG_PRIVATE_GROUP));
        Configuration::updateValue(M4pCustomerVerifyAccountTypes::CFG_GUS_CHECK, (int) (bool) Tools::getValue(M4pCustomerVerifyAccountTypes::CFG_GUS_CHECK));

        foreach (array_keys(M4pCustomerVerifyAccountTypes::textDefaults()) as $suffix) {
            $key = M4pCustomerVerifyAccountTypes::textKey($suffix);
            $values = [];
            foreach (Language::getLanguages(false) as $lang) {
                $values[(int) $lang['id_lang']] = trim(strip_tags((string) Tools::getValue($key . '_' . $lang['id_lang'])));
            }
            Configuration::updateValue($key, $values);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $switchValues
     *
     * @return array<string, mixed>
     */
    private function accountTypeForm(array $switchValues): array
    {
        $select = function (string $name, string $label, array $query, string $desc = ''): array {
            return ['type' => 'select', 'label' => $label, 'name' => $name, 'desc' => $desc, 'options' => ['query' => $query, 'id' => 'id', 'name' => 'name']];
        };
        $groups = [['id' => 0, 'name' => $this->trans('Default customer group of the shop', [], 'Modules.M4pcustomerverify.Admin')]];
        foreach ($this->getApprovalGroups() as $id => $name) {
            $groups[] = ['id' => $id, 'name' => $name];
        }

        return [
            'form' => [
                'legend' => ['title' => $this->trans('Account type on the registration form', [], 'Modules.M4pcustomerverify.Admin'), 'icon' => 'icon-user'],
                'description' => $this->trans('Used when "Only company accounts" is on. A private account works right away and is not queued.', [], 'Modules.M4pcustomerverify.Admin'),
                'input' => [
                    $select(M4pCustomerVerifyAccountTypes::CFG_TYPES, $this->trans('Accounts customers can create', [], 'Modules.M4pcustomerverify.Admin'), [
                        ['id' => M4pCustomerVerifyAccountTypes::BOTH, 'name' => $this->trans('Company and private – the customer chooses', [], 'Modules.M4pcustomerverify.Admin')],
                        ['id' => M4pCustomerVerifyAccountTypes::COMPANY, 'name' => $this->trans('Company only', [], 'Modules.M4pcustomerverify.Admin')],
                        ['id' => M4pCustomerVerifyAccountTypes::PRIVATE, 'name' => $this->trans('Private only', [], 'Modules.M4pcustomerverify.Admin')],
                    ]),
                    $select(M4pCustomerVerifyAccountTypes::CFG_DEFAULT, $this->trans('Selected when the form opens', [], 'Modules.M4pcustomerverify.Admin'), [
                        ['id' => M4pCustomerVerifyAccountTypes::BY_SHOP, 'name' => $this->trans('By the sales model (M4P – Shared settings)', [], 'Modules.M4pcustomerverify.Admin')],
                        ['id' => M4pCustomerVerifyAccountTypes::COMPANY, 'name' => $this->trans('Company', [], 'Modules.M4pcustomerverify.Admin')],
                        ['id' => M4pCustomerVerifyAccountTypes::PRIVATE, 'name' => $this->trans('Private person', [], 'Modules.M4pcustomerverify.Admin')],
                    ]),
                    $select(
                        M4pCustomerVerifyAccountTypes::CFG_COMPANY_GROUP,
                        $this->trans('Group of a company account until approval', [], 'Modules.M4pcustomerverify.Admin'),
                        $groups,
                        $this->trans('Prices the company sees before approval. Approval sets the "Group after approval". Net or gross prices follow the group setting in Customers > Groups.', [], 'Modules.M4pcustomerverify.Admin')
                    ),
                    $select(M4pCustomerVerifyAccountTypes::CFG_PRIVATE_GROUP, $this->trans('Group of private accounts', [], 'Modules.M4pcustomerverify.Admin'), $groups),
                    [
                        'type' => 'switch',
                        'label' => $this->trans('Accept only companies registered in GUS', [], 'Modules.M4pcustomerverify.Admin'),
                        'name' => M4pCustomerVerifyAccountTypes::CFG_GUS_CHECK,
                        'is_bool' => true,
                        'values' => $switchValues,
                        'desc' => $this->trans('Works when the "GUS company lookup" module is enabled with a key for the production database. When GUS does not respond, the account is created.', [], 'Modules.M4pcustomerverify.Admin'),
                    ],
                ],
                'submit' => ['title' => $this->trans('Save', [], 'Modules.M4pcustomerverify.Admin'), 'name' => 'submitM4pCv'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function accountTypeTextsForm(): array
    {
        $labels = [
            'LEGEND' => $this->trans('Question above the choice', [], 'Modules.M4pcustomerverify.Admin'),
            'COMPANY_TITLE' => $this->trans('Company – name of the option', [], 'Modules.M4pcustomerverify.Admin'),
            'COMPANY_TEXT' => $this->trans('Company – line under the name', [], 'Modules.M4pcustomerverify.Admin'),
            'COMPANY_EMAIL_NOTE' => $this->trans('Company – hint under the e-mail', [], 'Modules.M4pcustomerverify.Admin'),
            'COMPANY_SUBMIT' => $this->trans('Company – button', [], 'Modules.M4pcustomerverify.Admin'),
            'PRIVATE_TITLE' => $this->trans('Private – name of the option', [], 'Modules.M4pcustomerverify.Admin'),
            'PRIVATE_TEXT' => $this->trans('Private – line under the name', [], 'Modules.M4pcustomerverify.Admin'),
            'PRIVATE_EMAIL_NOTE' => $this->trans('Private – hint under the e-mail', [], 'Modules.M4pcustomerverify.Admin'),
            'PRIVATE_SUBMIT' => $this->trans('Private – button', [], 'Modules.M4pcustomerverify.Admin'),
            'NOTICE_REQUEST_TITLE' => $this->trans('After a company registers – title', [], 'Modules.M4pcustomerverify.Admin'),
            'NOTICE_REQUEST_TEXT' => $this->trans('After a company registers – sentence', [], 'Modules.M4pcustomerverify.Admin'),
            'NOTICE_APPROVED_TITLE' => $this->trans('After approval – title', [], 'Modules.M4pcustomerverify.Admin'),
            'NOTICE_APPROVED_TEXT' => $this->trans('After approval – sentence', [], 'Modules.M4pcustomerverify.Admin'),
            'NOTICE_PRIVATE_TITLE' => $this->trans('After a private person registers – title', [], 'Modules.M4pcustomerverify.Admin'),
            'NOTICE_PRIVATE_TEXT' => $this->trans('After a private person registers – sentence', [], 'Modules.M4pcustomerverify.Admin'),
        ];
        $inputs = [];
        foreach ($labels as $suffix => $label) {
            $inputs[] = ['type' => 'text', 'label' => $label, 'name' => M4pCustomerVerifyAccountTypes::textKey($suffix), 'lang' => true];
        }

        return [
            'form' => [
                'legend' => ['title' => $this->trans('Texts of the account type choice and notices', [], 'Modules.M4pcustomerverify.Admin'), 'icon' => 'icon-font'],
                'description' => $this->trans('The notices are shown once at the top of the home page. In them {company}, {nip} and {email} are replaced with the customer\'s company name, NIP and e-mail.', [], 'Modules.M4pcustomerverify.Admin'),
                'input' => $inputs,
                'submit' => ['title' => $this->trans('Save', [], 'Modules.M4pcustomerverify.Admin'), 'name' => 'submitM4pCv'],
            ],
        ];
    }
}
