<?php
/**
 * Google Sheets API integration for Med Africa
 */

defined('ABSPATH') || exit;

class MedAfrica_Sheets_API {

    private string $sheet_id;
    private string $api_key;

    private const COLUMNS = [
        'رقم التذكرة', 'التاريخ', 'الوقت', 'الاسم', 'اللقب',
        'المدينة', 'رقم الهاتف', 'رقم التتبع', 'النوع', 'الفئة',
        'الأولوية', 'الحالة', 'الوصف', 'المسؤول', 'ملاحظات'
    ];

    public function __construct() {
        $this->sheet_id = get_option('medafrica_sheets_id', '');
        $this->api_key  = get_option('medafrica_sheets_api_key', '');
    }

    /**
     * Fetch all rows from the complaints sheet
     */
    private function fetch_all_rows(): array {
        if (empty($this->sheet_id) || empty($this->api_key)) {
            return [];
        }

        $sheet_name = urlencode('الشكاوي');
        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s?key=%s',
            $this->sheet_id,
            $sheet_name,
            $this->api_key
        );

        $response = wp_remote_get($url, ['timeout' => 15]);

        if (is_wp_error($response)) {
            return [];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $rows = $body['values'] ?? [];

        if (count($rows) < 2) {
            return [];
        }

        // Remove header row
        array_shift($rows);

        $complaints = [];
        foreach ($rows as $index => $row) {
            $complaint = [];
            foreach (self::COLUMNS as $col_index => $col_name) {
                $complaint[$col_name] = $row[$col_index] ?? '';
            }
            // Store the actual row number (1-indexed, +2 for header offset)
            $complaint['_row'] = $index + 2;
            $complaints[] = $complaint;
        }

        return $complaints;
    }

    /**
     * Get complaints with optional filters
     */
    public function get_complaints(array $filters = []): array {
        $complaints = $this->fetch_all_rows();

        // Apply filters
        if (!empty($filters['status'])) {
            $complaints = array_filter($complaints, fn($c) => $c['الحالة'] === $filters['status']);
        }

        if (!empty($filters['priority'])) {
            $complaints = array_filter($complaints, fn($c) => $c['الأولوية'] === $filters['priority']);
        }

        if (!empty($filters['category'])) {
            $complaints = array_filter($complaints, fn($c) => $c['الفئة'] === $filters['category']);
        }

        if (!empty($filters['city'])) {
            $complaints = array_filter($complaints, fn($c) => $c['المدينة'] === $filters['city']);
        }

        if (!empty($filters['search'])) {
            $search = mb_strtolower($filters['search']);
            $complaints = array_filter($complaints, function ($c) use ($search) {
                return mb_strpos(mb_strtolower($c['الاسم']), $search) !== false
                    || mb_strpos(mb_strtolower($c['اللقب']), $search) !== false
                    || mb_strpos(mb_strtolower($c['رقم التذكرة']), $search) !== false
                    || mb_strpos(mb_strtolower($c['رقم الهاتف']), $search) !== false
                    || mb_strpos(mb_strtolower($c['الوصف']), $search) !== false;
            });
        }

        if (!empty($filters['date_from'])) {
            $from = strtotime($filters['date_from']);
            $complaints = array_filter($complaints, function ($c) use ($from) {
                $date = strtotime($c['التاريخ']);
                return $date !== false && $date >= $from;
            });
        }

        if (!empty($filters['date_to'])) {
            $to = strtotime($filters['date_to']) + 86400; // Include the end date
            $complaints = array_filter($complaints, function ($c) use ($to) {
                $date = strtotime($c['التاريخ']);
                return $date !== false && $date < $to;
            });
        }

        // Re-index after filtering
        return array_values($complaints);
    }

    /**
     * Update a single cell in Google Sheets
     */
    public function update_complaint(int $row_index, string $field, string $value): bool {
        if (empty($this->sheet_id) || empty($this->api_key)) {
            return false;
        }

        $col_index = array_search($field, self::COLUMNS);
        if ($col_index === false) {
            return false;
        }

        // Convert column index to letter (A=0, B=1, ...)
        $col_letter = chr(65 + $col_index);
        $sheet_name = 'الشكاوي';
        $range = urlencode("{$sheet_name}!{$col_letter}{$row_index}");

        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s?valueInputOption=USER_ENTERED&key=%s',
            $this->sheet_id,
            $range,
            $this->api_key
        );

        $response = wp_remote_request($url, [
            'method'  => 'PUT',
            'timeout' => 15,
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode([
                'values' => [[$value]]
            ]),
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        return $code >= 200 && $code < 300;
    }

    /**
     * Get dashboard statistics
     */
    public function get_stats(): array {
        $complaints = $this->fetch_all_rows();
        $total = count($complaints);

        $open = 0;
        $resolved = 0;
        $urgent = 0;
        $by_category = [];
        $by_city = [];
        $last_7_days = [];

        // Initialize last 7 days
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $last_7_days[$date] = 0;
        }

        foreach ($complaints as $complaint) {
            $status = $complaint['الحالة'];
            $priority = $complaint['الأولوية'];
            $category = $complaint['الفئة'];
            $city = $complaint['المدينة'];

            // Count open complaints
            if (in_array($status, ['جديد', 'قيد_المعالجة', 'في_الانتظار'], true)) {
                $open++;
            }

            // Count resolved
            if (in_array($status, ['محلول', 'مغلق'], true)) {
                $resolved++;
            }

            // Count urgent
            if ($priority === 'عاجل') {
                $urgent++;
            }

            // By category
            if ($category) {
                $by_category[$category] = ($by_category[$category] ?? 0) + 1;
            }

            // By city
            if ($city) {
                $by_city[$city] = ($by_city[$city] ?? 0) + 1;
            }

            // Last 7 days
            $complaint_date = date('Y-m-d', strtotime($complaint['التاريخ']));
            if (isset($last_7_days[$complaint_date])) {
                $last_7_days[$complaint_date]++;
            }
        }

        return [
            'total'       => $total,
            'open'        => $open,
            'resolved'    => $resolved,
            'urgent'      => $urgent,
            'by_category' => $by_category,
            'by_city'     => $by_city,
            'last_7_days' => $last_7_days,
        ];
    }

    /**
     * Test connection to Google Sheets
     */
    public function test_connection(): bool {
        if (empty($this->sheet_id) || empty($this->api_key)) {
            return false;
        }

        $url = sprintf(
            'https://sheets.googleapis.com/v4/spreadsheets/%s?key=%s&fields=spreadsheetId',
            $this->sheet_id,
            $this->api_key
        );

        $response = wp_remote_get($url, ['timeout' => 10]);

        if (is_wp_error($response)) {
            return false;
        }

        return wp_remote_retrieve_response_code($response) === 200;
    }
}
