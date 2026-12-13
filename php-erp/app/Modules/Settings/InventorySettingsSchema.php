<?php
declare(strict_types=1);

namespace Erp\Modules\Settings;

use InvalidArgumentException;

/** One canonical field definition shared by Inventory and Global Settings. */
final class InventorySettingsSchema
{
    public static function sections(): array
    {
        return [
            ['key' => 'operations', 'label' => 'Operations', 'fields' => [
                self::toggle('packages', 'Packages', 'Put your products in packs (e.g. parcels, boxes) and track them', false),
                self::toggle('batch_wave_cluster_transfers', 'Batch, Wave & Cluster Transfers', 'Optimize your transfers by grouping operations together and assigning jobs to workers', true),
                self::toggle('partner_specific_instructions', 'Partner-Specific Instructions', 'Display instructions tailored to the customer or vendor on inventory operations.', false),
                self::choice('shipping_policy', 'Shipping Policy', '', 'asap_backorders', [
                    ['value' => 'asap_backorders', 'label' => 'As soon as possible, with back orders'],
                    ['value' => 'all_ready', 'label' => 'When all products are ready'],
                ]),
                self::toggle('quality', 'Quality', 'Add quality checks to your transfer operations', true),
                self::toggle('quality_worksheet', 'Quality Worksheet', 'Create customizable worksheets for your quality checks', true, 'quality'),
                self::number('annual_inventory_day', 'Annual Inventory Date · Day', 'By default, next physical inventory will be scheduled at this date.', 31, 1, 31),
                self::choice('annual_inventory_month', 'Month', '', '12', self::months()),
                self::toggle('allow_spontaneous_returns', 'Allow Spontaneous Returns', 'Allow users to return products', false),
            ]],
            ['key' => 'barcode', 'label' => 'Barcode', 'fields' => [
                self::toggle('barcode_scanner', 'Barcode Scanner', 'Process operations faster with barcodes', true),
                self::choice('barcode_format', 'Barcode Format', '', 'default', [
                    ['value' => 'default', 'label' => 'Default Nomenclature'],
                    ['value' => 'gs1', 'label' => 'Default GS1 Nomenclature'],
                ], 'barcode_scanner'),
                self::toggle('stock_barcode_database', 'Stock Barcode Database', 'Create products easily by scanning using barcodelookup.com in barcode.', true),
            ]],
            ['key' => 'shipping', 'label' => 'Shipping', 'fields' => [
                self::toggle('delivery_methods', 'Delivery Methods', 'Compute shipping costs and use carrier services.', true),
                self::toggle('transport_management', 'Transport Management', 'Organize deliveries by dock, assign drivers and vehicles, and print consignment notes.', true),
                self::toggle('confirmation_email', 'Confirmation Email', 'Send an automatic confirmation email when Delivery Orders are done', false),
                self::toggle('text_confirmation', 'Text Confirmation', 'Send an automatic confirmation Text Message when Delivery Orders are done', true),
                self::choice('sms_template', 'SMS Template', '', 'delivery', [
                    ['value' => 'delivery', 'label' => 'Delivery: Send by SMS Text Message'],
                    ['value' => 'customer_automated', 'label' => 'Customer: Automated SMS'],
                    ['value' => 'calendar_event', 'label' => 'Calendar Event Reminder'],
                    ['value' => 'event_registration', 'label' => 'Event Registration: Confirmation'],
                    ['value' => 'event_reminder', 'label' => 'Event Registration Reminder'],
                    ['value' => 'frontdesk', 'label' => 'Frontdesk: Visitor Badge'],
                    ['value' => 'pos_order', 'label' => 'POS: Order Confirmation'],
                    ['value' => 'employee_presence', 'label' => 'Employee Presence Reminder'],
                ], 'text_confirmation'),
                self::toggle('signature', 'Signature', 'Require a signature on your delivery orders', false),
            ]],
            ['key' => 'products', 'label' => 'Products', 'fields' => [
                self::toggle('product_variants', 'Variants', '', true),
                self::toggle('units_of_measure', 'Units of Measure & Packagings', '', true),
            ]],
            ['key' => 'traceability', 'label' => 'Traceability', 'fields' => [
                self::toggle('lot_serial_numbers', 'Lots & Serial Numbers', '', true),
                self::toggle('print_gs1_lots', 'Print GS1 Barcodes for Lots & Serial Numbers', '', false, 'lot_serial_numbers'),
                self::toggle('expiration_dates', 'Expiration Dates', '', true, 'lot_serial_numbers'),
                self::toggle('show_lots_delivery_slips', 'Display Lots & Serial Numbers on Delivery Slips', '', false, 'lot_serial_numbers'),
                self::toggle('consignment', 'Consignment', '', false),
                self::toggle('show_lots_invoices', 'Display Lots & Serial Numbers on Invoices', '', false, 'lot_serial_numbers'),
            ]],
            ['key' => 'valuation', 'label' => 'Valuation', 'fields' => [
                self::toggle('landed_costs', 'Landed Costs', '', true),
                self::text('default_journal', 'Default Journal', '', '', 'landed_costs'),
            ]],
            ['key' => 'warehouse', 'label' => 'Warehouse', 'fields' => [
                self::toggle('storage_locations', 'Storage Locations', '', false),
                self::toggle('multi_step_routes', 'Multi-Step Routes', 'Use your own routes', false),
            ]],
            ['key' => 'advanced_scheduling', 'label' => 'Advanced Scheduling', 'fields' => [
                self::number('replenishment_horizon', 'Replenishment Horizon', "Configure your horizon to trigger reordering rules earlier to get a head start on replenishment and avoid delays, or trigger it just-in-time ('0 days') to avoid overstocking.", 365, 0, 3650, 'days'),
                self::toggle('security_lead_time_sales', 'Security Lead Time for Sales', '', false),
                self::number('days_to_purchase', 'Days to Purchase', 'Days needed to confirm a PO', 0, 0, 365, 'days'),
            ]],
            ['key' => 'logistics', 'label' => 'Logistics', 'fields' => [
                self::toggle('dropshipping', 'Dropshipping', 'Request your vendors to deliver to your customers', true),
                self::toggle('replenish_on_order', 'Replenish on Order (MTO)', 'Allow Make to Order, or automate PO, when a product is sold and get direct links between documents.', false),
            ]],
        ];
    }

    public static function defaults(): array
    {
        $values = [];
        foreach (self::sections() as $section) {
            foreach ($section['fields'] as $field) $values[$field['key']] = $field['default'];
        }
        return $values;
    }

    /** Merge older/partial JSON safely with current defaults. */
    public static function fromStored(?string $json): array
    {
        $defaults = self::defaults();
        if ($json === null || $json === '') return $defaults;
        try { $stored = json_decode($json, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return $defaults; }
        if (!is_array($stored)) return $defaults;
        $known = array_fill_keys(array_keys($defaults), true);
        try { return self::validate(array_intersect_key($stored, $known), $defaults); }
        catch (InvalidArgumentException) { return $defaults; }
    }

    public static function validate(mixed $input, ?array $base = null): array
    {
        if (!is_array($input)) throw new InvalidArgumentException('Inventory settings must be an object.');
        $defaults = self::defaults();
        $settings = $base ?? $defaults;
        $known = array_fill_keys(array_keys($defaults), true);
        $unknown = array_diff(array_keys($input), array_keys($known));
        if ($unknown) throw new InvalidArgumentException('Unsupported Inventory settings: ' . implode(', ', $unknown));

        foreach (self::sections() as $section) {
            foreach ($section['fields'] as $field) {
                $key = $field['key'];
                if (!array_key_exists($key, $input)) continue;
                $value = $input[$key];
                if ($field['type'] === 'toggle') {
                    $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($parsed === null) throw new InvalidArgumentException('Invalid value for ' . $field['label'] . '.');
                    $settings[$key] = $parsed;
                } elseif ($field['type'] === 'number') {
                    $parsed = filter_var($value, FILTER_VALIDATE_INT);
                    if ($parsed === false || $parsed < $field['min'] || $parsed > $field['max']) {
                        throw new InvalidArgumentException($field['label'] . ' must be between ' . $field['min'] . ' and ' . $field['max'] . '.');
                    }
                    $settings[$key] = $parsed;
                } else {
                    if (!is_scalar($value)) throw new InvalidArgumentException('Invalid value for ' . $field['label'] . '.');
                    $value = trim((string)$value);
                    if ($field['type'] === 'choice') {
                        $allowed = array_column($field['options'], 'value');
                        if (!in_array($value, $allowed, true)) throw new InvalidArgumentException('Choose a supported value for ' . $field['label'] . '.');
                    } elseif ((function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > 190) {
                        throw new InvalidArgumentException($field['label'] . ' must be 190 characters or fewer.');
                    }
                    $settings[$key] = $value;
                }
            }
        }
        if (!checkdate((int)$settings['annual_inventory_month'], (int)$settings['annual_inventory_day'], 2000)) {
            throw new InvalidArgumentException('Annual Inventory Date must be a valid day and month.');
        }
        return $settings;
    }

    private static function toggle(string $key, string $label, string $helper, bool $default, ?string $dependsOn = null): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'helper' => $helper, 'type' => 'toggle', 'default' => $default, 'ui_only' => true, 'depends_on' => $dependsOn], static fn (mixed $value): bool => $value !== null);
    }

    private static function choice(string $key, string $label, string $helper, string $default, array $options, ?string $dependsOn = null): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'helper' => $helper, 'type' => 'choice', 'default' => $default, 'options' => $options, 'ui_only' => true, 'depends_on' => $dependsOn], static fn (mixed $value): bool => $value !== null);
    }

    private static function number(string $key, string $label, string $helper, int $default, int $min, int $max, string $unit = '', ?string $dependsOn = null): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'helper' => $helper, 'type' => 'number', 'default' => $default, 'min' => $min, 'max' => $max, 'unit' => $unit, 'ui_only' => true, 'depends_on' => $dependsOn], static fn (mixed $value): bool => $value !== null);
    }

    private static function text(string $key, string $label, string $helper, string $default, ?string $dependsOn = null): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'helper' => $helper, 'type' => 'text', 'default' => $default, 'max' => 190, 'ui_only' => true, 'depends_on' => $dependsOn], static fn (mixed $value): bool => $value !== null);
    }

    private static function months(): array
    {
        $months = [];
        for ($month = 1; $month <= 12; $month++) $months[] = ['value' => str_pad((string)$month, 2, '0', STR_PAD_LEFT), 'label' => date('F', mktime(0, 0, 0, $month, 1, 2000))];
        return $months;
    }
}
