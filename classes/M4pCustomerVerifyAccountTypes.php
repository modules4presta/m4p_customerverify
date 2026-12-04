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

/**
 * Settings of the account type choice on the registration form: offered types, default, groups and texts.
 */
class M4pCustomerVerifyAccountTypes
{
    public const COMPANY = 'company';
    public const PRIVATE = 'private';
    public const BOTH = 'both';
    /** Default selection follows the sales model of m4p_core (consumer view: private). */
    public const BY_SHOP = 'shop';

    public const CFG_TYPES = 'M4P_CV_TYPES';
    public const CFG_DEFAULT = 'M4P_CV_DEFAULT_TYPE';
    public const CFG_COMPANY_GROUP = 'M4P_CV_COMPANY_GROUP';
    public const CFG_PRIVATE_GROUP = 'M4P_CV_PRIVATE_GROUP';
    public const CFG_GUS_CHECK = 'M4P_CV_GUS_CHECK';

    /**
     * @return string[]
     */
    public static function settingKeys(): array
    {
        return [self::CFG_TYPES, self::CFG_DEFAULT, self::CFG_COMPANY_GROUP, self::CFG_PRIVATE_GROUP, self::CFG_GUS_CHECK];
    }

    /**
     * Texts of the choice per language, key suffix => [Polish, English default].
     *
     * @return array<string, array{pl: string, default: string}>
     */
    public static function textDefaults(): array
    {
        return [
            'LEGEND' => ['pl' => 'Dla kogo konto?', 'default' => 'Who is the account for?'],
            'COMPANY_TITLE' => ['pl' => 'Firma', 'default' => 'Company'],
            'COMPANY_TEXT' => ['pl' => 'faktura VAT na NIP, ceny netto, aktywacja po sprawdzeniu firmy', 'default' => 'VAT invoice to your NIP, net prices, activation after we check the company'],
            'COMPANY_EMAIL_NOTE' => ['pl' => 'Na ten adres wyślemy potwierdzenie i informację o aktywacji konta.', 'default' => 'We will send the confirmation and the account activation notice to this address.'],
            'COMPANY_SUBMIT' => ['pl' => 'Wyślij wniosek o konto', 'default' => 'Send the account request'],
            'PRIVATE_TITLE' => ['pl' => 'Osoba prywatna', 'default' => 'Private person'],
            'PRIVATE_TEXT' => ['pl' => 'ceny z VAT, konto działa od razu', 'default' => 'prices with VAT, the account works right away'],
            'PRIVATE_EMAIL_NOTE' => ['pl' => 'Na ten adres wyślemy potwierdzenie konta i zamówień.', 'default' => 'We will send the account and order confirmations to this address.'],
            'PRIVATE_SUBMIT' => ['pl' => 'Załóż konto', 'default' => 'Create account'],
            'NOTICE_REQUEST_TITLE' => ['pl' => 'Konto założone, możesz zamawiać', 'default' => 'Your account is ready, you can order'],
            'NOTICE_REQUEST_TEXT' => ['pl' => 'Do czasu sprawdzenia firmy {company} ceny w sklepie są z VAT. Po sprawdzeniu zobaczysz ceny netto z cennika firmy i dostaniesz e-mail na {email}.', 'default' => 'Until we check {company}, prices in the shop include VAT. Once it is checked, you will see the net prices of the company price list and get an e-mail at {email}.'],
            'NOTICE_APPROVED_TITLE' => ['pl' => 'Konto firmowe zaakceptowane', 'default' => 'Company account approved'],
            'NOTICE_APPROVED_TEXT' => ['pl' => 'Ceny w sklepie są teraz netto, z cennika Twojej firmy. Faktury wystawiamy na NIP {nip}.', 'default' => 'Prices in the shop are now net, from the price list of your company. Invoices are issued to the tax number {nip}.'],
            'NOTICE_PRIVATE_TITLE' => ['pl' => 'Konto założone, możesz zamawiać', 'default' => 'Your account is ready, you can order'],
            'NOTICE_PRIVATE_TEXT' => ['pl' => 'Ceny w sklepie są z VAT. Potwierdzenie wysłaliśmy na {email}.', 'default' => 'Prices in the shop include VAT. We have sent the confirmation to {email}.'],
        ];
    }

    public static function textKey(string $suffix): string
    {
        return 'M4P_CV_TEXT_' . $suffix;
    }

    /**
     * Writes the settings and texts that are not set yet.
     */
    public static function installSettings(): bool
    {
        $defaults = [self::CFG_TYPES => self::BOTH, self::CFG_DEFAULT => self::BY_SHOP, self::CFG_COMPANY_GROUP => '0', self::CFG_GUS_CHECK => '1'];
        foreach ($defaults as $key => $value) {
            if (!Configuration::hasKey($key)) {
                Configuration::updateValue($key, $value);
            }
        }
        if (!(int) Configuration::get(self::CFG_PRIVATE_GROUP)) {
            Configuration::updateValue(self::CFG_PRIVATE_GROUP, self::createRetailGroup((int) Configuration::get('PS_CUSTOMER_GROUP')));
        }

        foreach (self::textDefaults() as $suffix => $text) {
            $values = [];
            foreach (Language::getLanguages(false) as $lang) {
                $idLang = (int) $lang['id_lang'];
                $current = (string) Configuration::get(self::textKey($suffix), $idLang);
                $values[$idLang] = $current !== '' ? $current : ($lang['iso_code'] === 'pl' ? $text['pl'] : $text['default']);
            }
            Configuration::updateValue(self::textKey($suffix), $values);
        }

        return true;
    }

    public static function deleteSettings(): void
    {
        foreach (self::settingKeys() as $key) {
            Configuration::deleteByName($key);
        }
        foreach (array_keys(self::textDefaults()) as $suffix) {
            Configuration::deleteByName(self::textKey($suffix));
        }
    }

    /**
     * Creates the group of retail customers: prices with tax, the same categories and modules as the template group.
     *
     * @return int id of the new group, 0 when it could not be saved
     */
    public static function createRetailGroup(int $templateGroupId): int
    {
        $group = new Group();
        foreach (Language::getLanguages(false) as $lang) {
            $group->name[(int) $lang['id_lang']] = $lang['iso_code'] === 'pl' ? 'Klient detaliczny' : 'Retail customer';
        }
        $group->reduction = 0;
        $group->price_display_method = PS_TAX_INC;
        $group->show_prices = 1;
        if (!$group->add()) {
            return 0;
        }

        $id = (int) $group->id;
        $db = Db::getInstance();
        $db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . 'category_group` (`id_category`, `id_group`)
            SELECT `id_category`, ' . $id . ' FROM `' . _DB_PREFIX_ . 'category_group` WHERE `id_group` = ' . $templateGroupId);
        $db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . 'module_group` (`id_module`, `id_shop`, `id_group`)
            SELECT `id_module`, `id_shop`, ' . $id . ' FROM `' . _DB_PREFIX_ . 'module_group` WHERE `id_group` = ' . $templateGroupId);

        return $id;
    }

    /**
     * @return string[]
     */
    public static function offered(): array
    {
        $setting = (string) Configuration::get(self::CFG_TYPES);

        return in_array($setting, [self::COMPANY, self::PRIVATE], true) ? [$setting] : [self::COMPANY, self::PRIVATE];
    }

    /**
     * The submitted type when it is offered, otherwise the configured default.
     */
    public static function current(Context $context, string $submitted): string
    {
        $offered = self::offered();
        if (in_array($submitted, $offered, true)) {
            return $submitted;
        }

        $default = (string) Configuration::get(self::CFG_DEFAULT);
        if ($default === self::BY_SHOP) {
            $default = self::shopSellsToConsumers($context) ? self::PRIVATE : self::COMPANY;
        }

        return in_array($default, $offered, true) ? $default : $offered[0];
    }

    private static function shopSellsToConsumers(Context $context): bool
    {
        return Module::isEnabled('m4p_core') && Module::getInstanceByName('m4p_core') && class_exists('M4pCoreShopMode')
            && M4pCoreShopMode::isB2c($context);
    }

    public static function text(string $suffix, int $idLang): string
    {
        return (string) Configuration::get(self::textKey($suffix), $idLang);
    }

    /**
     * Title, line, e-mail hint and button text of each offered type.
     *
     * @return array<string, array{title: string, text: string, email_note: string, submit: string}>
     */
    public static function texts(int $idLang): array
    {
        $types = [];
        foreach (self::offered() as $type) {
            $prefix = strtoupper($type) . '_';
            $types[$type] = [
                'title' => self::text($prefix . 'TITLE', $idLang),
                'text' => self::text($prefix . 'TEXT', $idLang),
                'email_note' => self::text($prefix . 'EMAIL_NOTE', $idLang),
                'submit' => self::text($prefix . 'SUBMIT', $idLang),
            ];
        }

        return $types;
    }

    /**
     * One-time home page notice with the customer's company, tax number and e-mail in place of {company}, {nip}, {email}.
     *
     * @return array{title: string, text: string}
     */
    public static function notice(string $suffix, Customer $customer, int $idLang): array
    {
        $nip = (string) $customer->siret;
        if (preg_match('/^\d{10}$/', $nip)) {
            $nip = substr($nip, 0, 3) . ' ' . substr($nip, 3, 3) . ' ' . substr($nip, 6, 2) . ' ' . substr($nip, 8, 2);
        }
        $values = ['{company}' => (string) $customer->company, '{nip}' => $nip, '{email}' => (string) $customer->email];

        return [
            'title' => strtr(self::text('NOTICE_' . $suffix . '_TITLE', $idLang), $values),
            'text' => strtr(self::text('NOTICE_' . $suffix . '_TEXT', $idLang), $values),
        ];
    }

    /**
     * Sets the registration group of a new account: default group and the only group (0 keeps the shop's default).
     */
    public static function assignGroup(Customer $customer, int $idGroup): void
    {
        if ($idGroup <= 0 || !Validate::isLoadedObject(new Group($idGroup))) {
            return;
        }

        $customer->id_default_group = $idGroup;
        $customer->update();
        $customer->updateGroup([$idGroup]);
    }
}
