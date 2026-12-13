<?php
declare(strict_types=1);

namespace Erp\Modules\Settings;

use DateTimeZone;
use InvalidArgumentException;
use PDO;

final class SystemSettingsRepository
{
    private const FIELDS = [
        'primary_color', 'accent_color', 'font_family', 'font_size', 'logo_size',
        'timezone', 'number_format', 'fiscal_year_start', 'working_days_mask',
        'multi_warehouse_enabled', 'bin_tracking_enabled', 'lot_tracking_enabled',
        'low_stock_alerts_enabled', 'taxes_enabled', 'invoice_auto_numbering_enabled',
        'sales_approval_enabled', 'purchase_approval_enabled', 'email_notifications_enabled',
    ];

    private const BOOLEAN_FIELDS = [
        'multi_warehouse_enabled', 'bin_tracking_enabled', 'lot_tracking_enabled',
        'low_stock_alerts_enabled', 'taxes_enabled', 'invoice_auto_numbering_enabled',
        'sales_approval_enabled', 'purchase_approval_enabled', 'email_notifications_enabled',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function defaults(): array
    {
        return [
            'primary_color' => '#714B67',
            'accent_color' => '#087F83',
            'font_family' => 'inter',
            'font_size' => 15,
            'logo_size' => 'medium',
            'timezone' => 'Asia/Dhaka',
            'number_format' => 'en-BD',
            'fiscal_year_start' => '07-01',
            'working_days_mask' => 31,
            'multi_warehouse_enabled' => true,
            'bin_tracking_enabled' => false,
            'lot_tracking_enabled' => false,
            'low_stock_alerts_enabled' => true,
            'taxes_enabled' => true,
            'invoice_auto_numbering_enabled' => true,
            'sales_approval_enabled' => false,
            'purchase_approval_enabled' => false,
            'email_notifications_enabled' => true,
            'inventory_settings' => InventorySettingsSchema::defaults(),
        ];
    }

    public function get(): array
    {
        $row = $this->pdo->query('SELECT ' . implode(',', self::FIELDS) . ', inventory_settings_json FROM erp_app_settings WHERE id = 1')->fetch();
        if (!$row) return self::defaults();
        foreach (self::BOOLEAN_FIELDS as $field) $row[$field] = (bool)$row[$field];
        $row['font_size'] = (int)$row['font_size'];
        $row['working_days_mask'] = (int)$row['working_days_mask'];
        $row['inventory_settings'] = InventorySettingsSchema::fromStored($row['inventory_settings_json'] ?? null);
        unset($row['inventory_settings_json']);
        return $row;
    }

    public function save(array $input, int $userId): array
    {
        $allowed = array_merge(self::FIELDS, ['inventory_settings']);
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown) throw new InvalidArgumentException('Unsupported Settings fields: ' . implode(', ', $unknown));
        foreach ($input as $field => $value) {
            if ($field !== 'inventory_settings' && !is_scalar($value)) throw new InvalidArgumentException('Invalid value for ' . str_replace('_', ' ', (string)$field) . '.');
        }

        $current = $this->get();
        $inventorySettings = array_key_exists('inventory_settings', $input)
            ? InventorySettingsSchema::validate($input['inventory_settings'], $current['inventory_settings'])
            : $current['inventory_settings'];
        unset($current['inventory_settings']);
        $settings = $current;
        foreach ($settings as $field => $default) {
            if (!array_key_exists($field, $input)) continue;
            $settings[$field] = in_array($field, self::BOOLEAN_FIELDS, true)
                ? $this->booleanValue($input[$field], $field)
                : $input[$field];
        }

        foreach (['primary_color', 'accent_color'] as $field) {
            $value = strtoupper(trim((string)$settings[$field]));
            if (preg_match('/^#[0-9A-F]{6}$/', $value) !== 1) throw new InvalidArgumentException(ucfirst(str_replace('_', ' ', $field)) . ' must be a six-digit hexadecimal color.');
            $settings[$field] = $value;
        }
        if (!in_array($settings['font_family'], ['inter', 'segoe', 'roboto', 'arial', 'system'], true)) throw new InvalidArgumentException('Choose a supported font family.');
        $settings['font_size'] = filter_var($settings['font_size'], FILTER_VALIDATE_INT);
        if (!in_array($settings['font_size'], [13, 14, 15, 16], true)) throw new InvalidArgumentException('Font size must be 13, 14, 15, or 16 px.');
        if (!in_array($settings['logo_size'], ['compact', 'medium', 'large'], true)) throw new InvalidArgumentException('Choose a supported logo size.');
        $timezone = trim((string)$settings['timezone']);
        try { new DateTimeZone($timezone); } catch (\Throwable) { throw new InvalidArgumentException('Choose a valid timezone.'); }
        $settings['timezone'] = $timezone;
        if (!in_array($settings['number_format'], ['en-BD', 'bn-BD', 'en-US'], true)) throw new InvalidArgumentException('Choose a supported number format.');
        $fiscalStart = trim((string)$settings['fiscal_year_start']);
        if (preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/', $fiscalStart) !== 1 || !checkdate((int)substr($fiscalStart, 0, 2), (int)substr($fiscalStart, 3, 2), 2000)) {
            throw new InvalidArgumentException('Fiscal year start must be a valid MM-DD date.');
        }
        $settings['fiscal_year_start'] = $fiscalStart;
        $settings['working_days_mask'] = filter_var($settings['working_days_mask'], FILTER_VALIDATE_INT);
        if ($settings['working_days_mask'] === false || $settings['working_days_mask'] < 1 || $settings['working_days_mask'] > 127) throw new InvalidArgumentException('Select at least one working day.');

        $inventoryJson = json_encode($inventorySettings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $columns = array_merge(self::FIELDS, ['inventory_settings_json', 'updated_by']);
        $values = array_merge($settings, ['inventory_settings_json' => $inventoryJson, 'updated_by' => $userId]);
        $insertColumns = implode(',', array_merge(['id'], $columns));
        $placeholders = implode(',', array_merge(['1'], array_map(static fn (string $field): string => ':' . $field, $columns)));
        $updates = implode(',', array_map(static fn (string $field): string => $field . ' = VALUES(' . $field . ')', $columns));
        $statement = $this->pdo->prepare('INSERT INTO erp_app_settings (' . $insertColumns . ') VALUES (' . $placeholders . ') ON DUPLICATE KEY UPDATE ' . $updates);
        $statement->execute($values);
        return $this->get();
    }

    public function saveInventorySettings(array $input, int $userId): array
    {
        return $this->save(['inventory_settings' => $input], $userId)['inventory_settings'];
    }

    private function booleanValue(mixed $value, string $field): bool
    {
        $result = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($result === null) throw new InvalidArgumentException('Invalid value for ' . str_replace('_', ' ', $field) . '.');
        return $result;
    }
}
