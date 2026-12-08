<?php

namespace App\Support\Export;

use App\Models;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Every list in the portal that can be exported (and, for setup lists, imported). */
class Datasets
{
    /** Never written to a file. */
    private const HIDDEN = ['uuid', 'password', 'remember_token', 'profile', 'pollurl', 'old_values_raw', 'fingerprint', 'device_details', 'data', 'deleted_at'];

    /** Foreign key => [table, columns that make up its name]. */
    private const LOOKUPS = [
        'customer_id' => ['customers', ['name', 'surname']],
        'customerprofession_id' => ['customerprofessions', ['registrationnumber']],
        'profession_id' => ['professions', ['name']],
        'tire_id' => ['tires', ['name']],
        'registertype_id' => ['registertypes', ['name']],
        'customertype_id' => ['customertypes', ['name']],
        'customrtype_id' => ['customertypes', ['name']],
        'certificatetype_id' => ['certificatetypes', ['name']],
        'applicationtype_id' => ['applicationtypes', ['name']],
        'currency_id' => ['currencies', ['name']],
        'base_currency_id' => ['currencies', ['name']],
        'secondary_currency_id' => ['currencies', ['name']],
        'province_id' => ['provinces', ['name']],
        'city_id' => ['cities', ['name']],
        'nationality_id' => ['nationalities', ['name']],
        'employmentlocation_id' => ['employmentlocations', ['name']],
        'employmentstatus_id' => ['employmentstatuses', ['name']],
        'bank_id' => ['banks', ['name']],
        'institution_id' => ['institutions', ['name']],
        'document_id' => ['documents', ['name']],
        'qualificationlevel_id' => ['qualificationlevels', ['name']],
        'qualificationcategory_id' => ['qualificationcategories', ['name']],
        'otherservice_id' => ['otherservices', ['name']],
        'accreditation_id' => ['accreditations', ['name']],
        'election_id' => ['elections', ['name']],
        'invoice_id' => ['invoices', ['invoice_number']],
        'supplier_id' => ['suppliers', ['name']],
        'account_id' => ['chart_of_accounts', ['code', 'name']],
        'user_id' => ['users', ['name', 'surname']],
        'createdby' => ['users', ['name', 'surname']],
        'created_by' => ['users', ['name', 'surname']],
        'approvedby' => ['users', ['name', 'surname']],
        'verifiedby' => ['users', ['name', 'surname']],
        'receipted_by' => ['users', ['name', 'surname']],
        'assessed_by' => ['users', ['name', 'surname']],
        'council_released_by' => ['users', ['name', 'surname']],
        'addedby' => ['users', ['name', 'surname']],
    ];

    /**
     * key => [title, permission, page route, model for import, columns that identify a row, import columns]
     * The key is the table name.
     */
    public static function all(): array
    {
        $d = fn (string $title, string $permission, ?string $route = null) => compact('title', 'permission', 'route');
        $i = fn (string $title, string $permission, ?string $route, string $model, array $match, array $columns) => compact('title', 'permission', 'route', 'model', 'match', 'columns');

        return [
            // The lists on the Data Management page, one per tab
            'professionimports' => $d('Imported professions', 'datamanagement.access', 'datamanagement.index'),
            'customerimports' => $d('Imported customers', 'datamanagement.access', 'datamanagement.index'),
            'customeruserimports' => $d('Imported users', 'datamanagement.access', 'datamanagement.index'),
            'customerprofessionimports' => $d('Imported customer professions', 'datamanagement.access', 'datamanagement.index'),
            'customerregistrationimports' => $d('Imported customer registrations', 'datamanagement.access', 'datamanagement.index'),
            'customerapplicationimports' => $d('Imported customer applications', 'datamanagement.access', 'datamanagement.index'),
            'customercdpimports' => $d('Imported subscription points', 'datamanagement.access', 'datamanagement.index'),
            'otherapplicationinstitutionimports' => $d('Institutions', 'datamanagement.access', 'datamanagement.index') + [
                'only' => ['tradename', 'institution_type', 'institution_subtype', 'nature', 'institution_class', 'registration_no',
                    'registration_date', 'phone', 'email', 'address', 'city', 'province', 'customer_id', 'status'],
                'labels' => ['tradename' => 'Institution', 'institution_type' => 'Type', 'institution_subtype' => 'Sub type', 'institution_class' => 'Class',
                    'registration_no' => 'Reg No', 'registration_date' => 'Registered', 'customer_id' => 'Practitioner-in-charge'],
            ],

            'customers' => $d('Customers', 'customers.access', 'customers.index'),
            'customerprofessions' => $d('Customer professions', 'customers.access', 'customers.index'),
            'customerregistrations' => $d('Registrations', 'registrations.access', 'registrationapprovals.index'),
            'customerapplications' => $d('Practising applications and subscriptions', 'applications.access', 'applicationapprovals.index'),
            'otherapplications' => $d('Other applications', 'otherapplicationapproval.access', 'otherapplicationapprovals.index'),
            'mycdps' => $d('CPD submissions', 'cdpapprovals.access', 'cdpapprovals.index'),
            'customercontacts' => $d('Customer contacts', 'contact.access', 'customercontactreport.index'),
            'customeremployments' => $d('Employment details', 'customers.access'),
            'studentqualifications' => $d('Student qualifications', 'customers.access'),
            'studentplacements' => $d('Student placements', 'customers.access'),
            'practitionermachines' => $d('Machines', 'customers.access', 'machines.index'),
            'customerhistoricaldata' => $d('Historical data', 'historicaldataapprovals.access', 'historicaldataapprovals.index'),

            'professions' => $i('Professions', 'professions.access', 'professions.index', Models\Profession::class, ['name'], ['name', 'prefix']),
            'tires' => $i('Tiers', 'tire.access', 'tires.index', Models\Tire::class, ['name'], ['name']),
            'institutions' => $i('Training institutions', 'institution.access', 'institutions.index', Models\Institution::class, ['name'], ['name', 'accredited']),
            'qualifications' => $i('Qualifications', 'institution.access', 'institutions.index', Models\Qualification::class, ['profession_id', 'institution_id', 'name'], ['profession_id', 'institution_id', 'name']),
            'accreditations' => $i('Accreditations', 'institution.access', 'accreditations.index', Models\Accreditation::class, ['name'], ['name', 'description', 'status']),
            'documents' => $i('Documents', 'configurations.access', 'configurations.index', Models\Document::class, ['name'], ['name', 'group']),
            'nationalities' => $i('Nationalities', 'configurations.access', 'configurations.index', Models\Nationality::class, ['name'], ['name', 'code']),
            'provinces' => $i('Provinces', 'configurations.access', 'configurations.index', Models\Province::class, ['name'], ['name']),
            'cities' => $i('Cities', 'configurations.access', 'configurations.index', Models\City::class, ['name', 'province_id'], ['name', 'province_id']),
            'registertypes' => $i('Register types', 'configurations.access', 'configurations.index', Models\Registertype::class, ['name'], ['name']),
            'customertypes' => $i('Customer types', 'configurations.access', 'configurations.index', Models\Customertype::class, ['name'], ['name']),
            'employmentlocations' => $i('Employment locations', 'configurations.access', 'configurations.index', Models\Employmentlocation::class, ['name'], ['name']),
            'employmentstatuses' => $i('Employment statuses', 'configurations.access', 'configurations.index', Models\Employmentstatus::class, ['name'], ['name']),
            'qualificationlevels' => $i('Qualification levels', 'configurations.access', 'configurations.index', Models\Qualificationlevel::class, ['name'], ['name']),
            'qualificationcategories' => $i('Qualification categories', 'configurations.access', 'configurations.index', Models\Qualificationcategory::class, ['name'], ['name', 'requireapproval']),
            'currencies' => $i('Currencies', 'currency.access', 'currencies.index', Models\Currency::class, ['name'], ['name', 'status']),
            'banks' => $i('Banks', 'banks.access', 'banks.index', Models\Bank::class, ['name'], ['name', 'account_name']),

            'invoices' => $d('Invoices', 'invoices.access', 'invoices.index'),
            'receipts' => $d('Receipts', 'invoices.access', 'paidinvoices.index'),
            'suspenses' => $d('Wallet deposits', 'invoices.access', 'financereports.index'),
            'proofofpayments' => $d('Proofs of payment', 'invoices.access', 'invoices.index'),
            'manualpayments' => $d('Manual payments', 'invoices.access', 'invoices.index'),
            'paynowtransactions' => $d('Online payments', 'invoices.access', 'invoices.index'),
            'banktransactions' => $d('Bank transactions', 'banktransactions.access', 'banktransactions.index'),
            'bankaccounts' => $d('Bank accounts', 'banks.access', 'banks.index'),
            'exchangerates' => $d('Exchange rates', 'exchangerate.access', 'exchangerates.index'),
            'settlementsplits' => $d('Settlement splits', 'settlementsplits.access', 'settlementsplits.index'),
            'paymentchannels' => $d('Payment channels', 'paymentchannels.access', 'paymentchannels.index'),
            'registrationfees' => $d('Registration fees', 'registrationfees.access', 'registrationfees.index'),
            'applicationfees' => $d('Application fees', 'applicationfees.access', 'applicationfees.index'),
            'renewalfees' => $d('Subscription fees', 'renewalconfiguration.access', 'renewalconfigurations.index'),
            'penalties' => $d('Penalties', 'penalties.access', 'penalities.index'),
            'penalty_periods' => $d('Penalty periods', 'penaltyperiods.access', 'penaltyperiods.index'),
            'restorationfees' => $d('Restoration fees', 'restoration.access', 'restorationfees.index'),
            'discounts' => $d('Discounts', 'discounts.access', 'discounts.index'),
            'otherservices' => $i('Other services', 'otherservices.access', 'otherservices.index', Models\Otherservice::class, ['name'],
                ['name', 'currency_id', 'amount', 'generalledger', 'sageitemcode', 'generatecertificate', 'requireapproval', 'expiretype', 'practisingonly', 'requiretradename', 'isinstitution']),
            'sage_item_codes' => $d('Sage items', 'sageitems.access', 'sageitems.index'),
            'applicationsessions' => $d('Sessions', 'session.access', 'applicationsessions.index'),
            'professionconditions' => $d('Profession conditions', 'professions.access', 'professions.index'),

            'users' => $d('Users', 'users.access', 'users.index'),
            'roles' => $d('Roles', 'roles.access', 'roles.index'),
            'audit_logs' => $d('Audit log', 'datamanagement.access', 'auditlogs.index'),
            'login_histories' => $d('Login history', 'datamanagement.access', 'loginhistory.index'),
            'smsbroadcasts' => $d('SMS broadcasts', 'notifications.smsbroadcast.access', 'notifications.smsbroadcast'),
            'emailbroadcasts' => $d('Email broadcasts', 'notifications.emailbroadcast.access', 'notifications.emailbroadcast'),
            'journals' => $d('Journals', 'journals.access', 'admin.journals'),
            'newsletters' => $d('Newsletters', 'newsletters.access', 'admin.newsletters'),
            'elections' => $d('Elections', 'misclaneous.elections.access', 'misclaneous.elections'),
            'activities' => $d('Activities', 'admin.acitivities.access', 'admin.activities'),

            'accounting_periods' => $d('Accounting periods', 'accounting.periods.access', 'accounting.periods'),
            'chart_of_accounts' => $d('Chart of accounts', 'accounting.chart-of-accounts.access', 'accounting.chart-of-accounts'),
            'journal_entries' => $d('Journal entries', 'accounting.journal-entries.access', 'accounting.journal-entries'),
            'suppliers' => $d('Suppliers', 'accounting.suppliers.access', 'accounting.suppliers'),
            'accounts_payable_invoices' => $d('AP invoices', 'accounting.ap-invoices.access', 'accounting.ap-invoices'),
            'accounts_payable_payments' => $d('AP payments', 'accounting.ap-payments.access', 'accounting.ap-payments'),
            'accounts_receivable_invoices' => $d('AR invoices', 'accounting.ar-invoices.access', 'accounting.ar-invoices'),
            'accounts_receivable_receipts' => $d('AR receipts', 'accounting.ar-receipts.access', 'accounting.ar-receipts'),
            'tax_rates' => $d('Tax rates', 'accounting.tax-rates.access', 'accounting.tax-rates'),
            'budgets' => $d('Budgets', 'accounting.budgets.access', 'accounting.budgets'),
            'accounting_audit_trails' => $d('Accounting audit trail', 'accounting.audit-trail.access', 'accounting.audit-trail'),
            'cost_centers' => $d('Cost centres', 'accounting.cost-centers.access', 'accounting.cost-centers'),
        ];
    }

    public static function allowed(array $dataset): bool
    {
        $user = auth()->user();

        return $user !== null && (int) $user->accounttype_id === 1 && $user->can($dataset['permission']);
    }

    /** The datasets this person may export, optionally only those of one page. */
    public static function visible(?string $route = null): array
    {
        return array_filter(self::all(), fn ($d) => ($route === null || $d['route'] === $route) && self::allowed($d));
    }

    public static function heading(string $column): string
    {
        $labels = [
            'id' => 'ID', 'generalledger' => 'General ledger', 'sageitemcode' => 'Sage item code', 'generatecertificate' => 'Generate certificate',
            'requireapproval' => 'Require approval', 'expiretype' => 'Expire type', 'practisingonly' => 'Practising only',
            'requiretradename' => 'Require tradename', 'isinstitution' => 'Institution registration', 'customertype_id' => 'Customer type', 'createdby' => 'Created by', 'approvedby' => 'Approved by',
            'regnumber' => 'Reg number', 'tire_id' => 'Tier', 'customerprofession_id' => 'Registration number',
            'renewal_window_start_date' => 'Subscription window start', 'renewal_window_end_date' => 'Subscription window end',
        ];

        return $labels[$column] ?? Str::ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $column)));
    }

    /** id => name for a foreign key column. */
    public static function names(string $column): array
    {
        [$table, $parts] = self::LOOKUPS[$column];

        return DB::table($table)->get(array_merge(['id'], $parts))
            ->mapWithKeys(fn ($r) => [$r->id => trim(implode(' ', array_map(fn ($p) => (string) $r->{$p}, $parts)))])->all();
    }

    public static function isLookup(string $column): bool
    {
        return isset(self::LOOKUPS[$column]);
    }

    /** @return array{0: array, 1: array} headings and rows, with ids replaced by names */
    public static function data(string $key): array
    {
        $dataset = self::all()[$key] ?? [];
        $columns = $dataset['only'] ?? array_values(array_diff(Schema::getColumnListing($key), self::HIDDEN));
        $names = [];
        foreach ($columns as $column) {
            if (self::isLookup($column)) {
                $names[$column] = self::names($column);
            }
        }

        $query = DB::table($key)->select($columns);
        if (Schema::hasColumn($key, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        $rows = [];
        foreach ($query->orderBy('id')->cursor() as $record) {
            $row = [];
            foreach ($columns as $column) {
                $value = $record->{$column};
                if (isset($names[$column]) && $value !== null) {
                    $value = $names[$column][$value] ?? $value;
                }
                if ($column === 'applicationtype_id' && $value === 'RENEWAL') {
                    $value = 'SUBSCRIPTION';
                }
                $row[] = (string) $value;
            }
            $rows[] = $row;
        }

        if ($key === 'otherservices') {
            $codes = DB::table('sage_item_codes')->where('kind', 'service')->pluck('item_code', 'otherservice_id');
            $id = array_search('id', $columns, true);
            $rows = array_map(fn ($row) => [...$row, (string) ($codes[$row[$id]] ?? '')], $rows);
            $columns[] = 'sageitemcode';
        }

        return [array_map(fn ($c) => $dataset['labels'][$c] ?? self::heading($c), $columns), $rows];
    }
}
