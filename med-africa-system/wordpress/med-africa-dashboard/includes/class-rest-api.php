<?php
/**
 * REST API endpoints for Med Africa Dashboard
 */

defined('ABSPATH') || exit;

class MedAfrica_REST_API {

    private MedAfrica_Sheets_API $sheets;
    private const NAMESPACE = 'medafrica/v1';

    public function __construct(MedAfrica_Sheets_API $sheets) {
        $this->sheets = $sheets;
    }

    public function register_routes(): void {
        register_rest_route(self::NAMESPACE, '/stats', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_stats'],
            'permission_callback' => [$this, 'check_permissions'],
        ]);

        register_rest_route(self::NAMESPACE, '/complaints', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_complaints'],
            'permission_callback' => [$this, 'check_permissions'],
            'args'                => [
                'page'      => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
                'per_page'  => ['type' => 'integer', 'default' => 25, 'minimum' => 1, 'maximum' => 100],
                'status'    => ['type' => 'string', 'default' => ''],
                'priority'  => ['type' => 'string', 'default' => ''],
                'category'  => ['type' => 'string', 'default' => ''],
                'city'      => ['type' => 'string', 'default' => ''],
                'search'    => ['type' => 'string', 'default' => ''],
                'date_from' => ['type' => 'string', 'default' => ''],
                'date_to'   => ['type' => 'string', 'default' => ''],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/complaints/(?P<row>\d+)', [
            'methods'             => 'PUT',
            'callback'            => [$this, 'update_complaint'],
            'permission_callback' => [$this, 'check_permissions'],
            'args'                => [
                'row'   => ['type' => 'integer', 'required' => true],
                'field' => ['type' => 'string', 'required' => true],
                'value' => ['type' => 'string', 'required' => true],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/export', [
            'methods'             => 'GET',
            'callback'            => [$this, 'export_csv'],
            'permission_callback' => [$this, 'check_permissions'],
            'args'                => [
                'status'    => ['type' => 'string', 'default' => ''],
                'priority'  => ['type' => 'string', 'default' => ''],
                'category'  => ['type' => 'string', 'default' => ''],
                'city'      => ['type' => 'string', 'default' => ''],
                'search'    => ['type' => 'string', 'default' => ''],
                'date_from' => ['type' => 'string', 'default' => ''],
                'date_to'   => ['type' => 'string', 'default' => ''],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/test-connection', [
            'methods'             => 'POST',
            'callback'            => [$this, 'test_connection'],
            'permission_callback' => [$this, 'check_permissions'],
            'args'                => [
                'service' => ['type' => 'string', 'required' => true],
            ],
        ]);
    }

    public function check_permissions(): bool {
        return current_user_can('manage_options');
    }

    public function get_stats(): WP_REST_Response {
        $stats = $this->sheets->get_stats();
        return new WP_REST_Response($stats, 200);
    }

    public function get_complaints(WP_REST_Request $request): WP_REST_Response {
        $filters = [
            'status'    => $request->get_param('status'),
            'priority'  => $request->get_param('priority'),
            'category'  => $request->get_param('category'),
            'city'      => $request->get_param('city'),
            'search'    => $request->get_param('search'),
            'date_from' => $request->get_param('date_from'),
            'date_to'   => $request->get_param('date_to'),
        ];

        $all = $this->sheets->get_complaints($filters);
        $total = count($all);

        $page     = (int) $request->get_param('page');
        $per_page = (int) $request->get_param('per_page');
        $pages    = max(1, (int) ceil($total / $per_page));
        $offset   = ($page - 1) * $per_page;

        $data = array_slice($all, $offset, $per_page);

        return new WP_REST_Response([
            'data'  => $data,
            'total' => $total,
            'pages' => $pages,
        ], 200);
    }

    public function update_complaint(WP_REST_Request $request): WP_REST_Response {
        $row   = (int) $request->get_param('row');
        $field = $request->get_param('field');
        $value = $request->get_param('value');

        $success = $this->sheets->update_complaint($row, $field, $value);

        if (!$success) {
            return new WP_REST_Response(['success' => false, 'message' => 'فشل التحديث'], 500);
        }

        return new WP_REST_Response(['success' => true], 200);
    }

    public function export_csv(WP_REST_Request $request): WP_REST_Response {
        $filters = [
            'status'    => $request->get_param('status'),
            'priority'  => $request->get_param('priority'),
            'category'  => $request->get_param('category'),
            'city'      => $request->get_param('city'),
            'search'    => $request->get_param('search'),
            'date_from' => $request->get_param('date_from'),
            'date_to'   => $request->get_param('date_to'),
        ];

        $complaints = $this->sheets->get_complaints($filters);

        $columns = [
            'رقم التذكرة', 'التاريخ', 'الوقت', 'الاسم', 'اللقب',
            'المدينة', 'رقم الهاتف', 'رقم التتبع', 'النوع', 'الفئة',
            'الأولوية', 'الحالة', 'الوصف', 'المسؤول', 'ملاحظات'
        ];

        // Build CSV with BOM for Arabic support
        $csv = "\xEF\xBB\xBF";
        $csv .= implode(',', $columns) . "\n";

        foreach ($complaints as $row) {
            $values = [];
            foreach ($columns as $col) {
                $val = $row[$col] ?? '';
                $val = str_replace('"', '""', $val);
                $values[] = '"' . $val . '"';
            }
            $csv .= implode(',', $values) . "\n";
        }

        $response = new WP_REST_Response($csv, 200);
        $response->header('Content-Type', 'text/csv; charset=utf-8');
        $response->header('Content-Disposition', 'attachment; filename="complaints-' . date('Y-m-d') . '.csv"');

        return $response;
    }

    public function test_connection(WP_REST_Request $request): WP_REST_Response {
        $service = $request->get_param('service');

        switch ($service) {
            case 'sheets':
                $success = $this->sheets->test_connection();
                break;

            case 'whatsapp':
                $phone_id = get_option('medafrica_meta_phone_id', '');
                $token    = get_option('medafrica_meta_token', '');
                if (empty($phone_id) || empty($token)) {
                    return new WP_REST_Response(['success' => false, 'message' => 'بيانات مفقودة'], 200);
                }
                $url = "https://graph.facebook.com/v19.0/{$phone_id}";
                $resp = wp_remote_get($url, [
                    'timeout' => 10,
                    'headers' => ['Authorization' => "Bearer {$token}"],
                ]);
                $success = !is_wp_error($resp) && wp_remote_retrieve_response_code($resp) === 200;
                break;

            default:
                return new WP_REST_Response(['success' => false, 'message' => 'خدمة غير معروفة'], 400);
        }

        return new WP_REST_Response(['success' => $success], 200);
    }
}
