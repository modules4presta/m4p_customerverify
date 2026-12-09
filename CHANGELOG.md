# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.1] - 2026-12-06

### Changed

- The back office menu entry is named in the language of the panel: "Accounts to approve" in English, "Konta do
  akceptacji" in Polish, in every installed language after installing or updating the module.

## [2.0.0] - 2026-12-04

### Added

- "Who is the account for?" on the registration form with texts set per language in the back office (question, name and
  line of each type, hint under the e-mail, button), the offered types and the type selected when the form opens
  (company, private person, or by the sales model of `m4p_core`).
- Customer groups at registration: "Group of private accounts" for private accounts (created as "Retail customer" with
  prices including tax when none is set) and "Group of a company account until approval".
- "Accept only companies registered in GUS": with `m4p_getfromgus` enabled and a production key, a NIP that GUS does not
  know is rejected on submit.
- Registration script `views/js/registration.js` showing the fields of the chosen type, with `data-m4p-account-type-*`
  marks and the `$m4p_account_type` Smarty variable for themes.
- One-time home page notice after a private person registers.
- Title and sentence of each home page notice (after a company registers, after approval, after a private person
  registers) set per language in the back office, with `{company}`, `{nip}` (10 digits shown as `XXX XXX XX XX`) and
  `{email}` replaced with the customer's data.

### Changed

- The account type field is `account_type` with the values `company` and `private`.
- Company name and NIP are required for a company account only; with B2B mode the core fields are used, so they are
  never doubled. Empty fields get the core required error with the module's texts "Enter the company name" and
  "Enter the company NIP"; an invalid NIP reads "This NIP is invalid – check the digits".
- A private account is not queued, drops company name and NIP and keeps the social title; a company account has no
  social title.
- A company account keeps its company name and tax ID when the customer saves the account in the shop; only the back
  office changes them.
- The notices are message components: `alert alert-success m4p-msg m4p-msg--success m4p-cv-notice` with a title, a
  sentence and the theme's `#i-circle-check` icon when the theme sprite has it.

### Upgrade

- `upgrade/upgrade-1.4.0.php` writes the account type settings and texts that are not set yet and registers the
  `additionalCustomerFormFields` and `validateCustomerFormFields` hooks. It adds no table and keeps saved settings.

## [1.3.0] - 2026-11-17

### Added

- "Account active before approval" (off by default and after the upgrade): a company account can sign in
  and shop right after registering, with the default customer group, and stays in the approval queue.
  The shop gets the usual notice e-mail. After registering on the registration page the customer stays
  signed in and goes to the home page. Approve assigns the group and sends the "price list updated" e-mail
  (or "company account approved" when the group stays the same); Reject keeps the account as a regular
  one. The company option on the registration form says that regular prices apply until approval.
- One-time notices at the top of the home page content for a signed-in customer: after registering a
  company account with "Account active before approval" on, and after approval assigns a group. The page
  stays cacheable: a small script loads the notices from an uncached module controller, and each notice is
  removed once shown. Notices are kept in the `m4p_customerverify_notice` table.
- "Price list updated" e-mail, sent when approval assigns a group to an account that is already active.
- "Only the group after approval" (on by default and after the upgrade): an approved account keeps only
  the group set for approval, so prices and a full-page cache keyed on the customer's group follow that
  group. Off adds the group next to the existing ones.
- A group picker in each row of the approval queue, preselected with the group from the settings; any
  group except visitor and guest can be chosen, or "Do not change the group".

### Changed

- The main switch is called "Company account verification".
- Approve and Reject in the queue are form buttons (POST).
- Only switching a pending account from inactive to active in Customers counts as approval; other edits
  of a pending account leave it in the queue.

## [1.2.0] - 2026-10-21

### Added

- Company name and tax number (NIP or EU VAT number) on the registration form, required for a company
  account and saved in the customer's `company` and `siret`. A Polish NIP is checked by its checksum,
  an EU VAT number in VIES through `m4p_viesintegration` when that module is enabled.
- Company and tax number in the queue and in the notice e-mail to the shop.

### Changed

- The company account checkbox is an account type choice: private person or company.

## [1.1.0] - 2026-10-02

### Added

- "Only company accounts" mode: a checkbox on the registration form, and only the accounts that tick it
  are held for approval. Checkout and the identity page keep their forms. The upgrade leaves the mode
  off, so every new account is still held.
- Back-office queue in Customers > Accounts to approve, with Approve and Reject actions.
- A group assigned on approval (added and set as the default group).
- Rejection activates the account as a regular one and sends the customer an e-mail.

### Changed

- The pending notice is shown on the sign-in page through the shop's notifications, a page that
  full-page caches do not store.

### Removed

- The home page modal, its stylesheet and script.

## [1.0.0] - 2026-09-28

### Added

- New accounts are held inactive until an administrator activates them, with an e-mail to the shop
  at registration and an invitation to the customer at approval.
- A message for the customer right after registering.
- English and Polish translations, MIT license and the standard documentation set.

### Fixed

- English mail templates alongside the Polish ones.
- The pending notice expires after five minutes, so it does not depend on the theme rendering
  `displayAfterBodyOpeningTag`.
- The modal styles and script are registered as assets.
