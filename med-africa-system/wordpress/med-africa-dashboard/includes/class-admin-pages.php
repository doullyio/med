<?php
/**
 * Admin pages for Med Africa Dashboard
 */

defined('ABSPATH') || exit;

class MedAfrica_Admin_Pages {

    private MedAfrica_Sheets_API $sheets;

    public function __construct(MedAfrica_Sheets_API $sheets) {
        $this->sheets = $sheets;

        // Handle settings save
        add_action('admin_init', [$this, 'handle_settings_save']);
    }

    /**
     * Dashboard page — KPIs, charts, recent complaints
     */
    public function page_dashboard(): void {
        ?>
        <div class="wrap medafrica-wrap" dir="rtl">
            <h1 class="medafrica-title">📊 لوحة التحكم — Med Africa</h1>

            <!-- Alert banner for overdue urgent complaints -->
            <div id="ma-alert-banner" class="ma-alert-banner" style="display:none;">
                ⚠️ يوجد شكاوي عاجلة مر عليها أكثر من 48 ساعة!
            </div>

            <!-- KPI Cards -->
            <div class="ma-kpi-grid">
                <div class="ma-kpi-card">
                    <div class="ma-kpi-label">الإجمالي</div>
                    <div class="ma-kpi-value" id="kpi-total">—</div>
                </div>
                <div class="ma-kpi-card">
                    <div class="ma-kpi-label">المفتوحة</div>
                    <div class="ma-kpi-value ma-kpi-open" id="kpi-open">—</div>
                </div>
                <div class="ma-kpi-card">
                    <div class="ma-kpi-label">المحلولة</div>
                    <div class="ma-kpi-value ma-kpi-resolved" id="kpi-resolved">—</div>
                </div>
                <div class="ma-kpi-card">
                    <div class="ma-kpi-label">العاجلة</div>
                    <div class="ma-kpi-value ma-kpi-urgent" id="kpi-urgent">—</div>
                </div>
            </div>

            <!-- Charts -->
            <div class="ma-charts-grid">
                <div class="ma-chart-card">
                    <h3>الشكاوي — آخر 7 أيام</h3>
                    <canvas id="chart-7days"></canvas>
                </div>
                <div class="ma-chart-card">
                    <h3>التوزيع حسب الفئة</h3>
                    <canvas id="chart-categories"></canvas>
                </div>
            </div>

            <!-- Recent Complaints Table -->
            <div class="ma-card">
                <h3>آخر الشكاوي</h3>
                <table class="ma-table" id="recent-complaints-table">
                    <thead>
                        <tr>
                            <th>التذكرة</th>
                            <th>التاريخ</th>
                            <th>الاسم</th>
                            <th>المدينة</th>
                            <th>الفئة</th>
                            <th>الأولوية</th>
                            <th>الحالة</th>
                        </tr>
                    </thead>
                    <tbody id="recent-complaints-body">
                        <tr><td colspan="7" class="ma-loading">جاري التحميل...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    /**
     * Complaints list page — filters, table, pagination
     */
    public function page_complaints(): void {
        ?>
        <div class="wrap medafrica-wrap" dir="rtl">
            <h1 class="medafrica-title">📋 إدارة الشكاوي</h1>

            <!-- Filter Bar -->
            <div class="ma-card ma-filter-bar">
                <div class="ma-filter-row">
                    <input type="text" id="filter-search" class="ma-input" placeholder="بحث بالاسم، رقم التذكرة، الهاتف...">

                    <select id="filter-status" class="ma-select">
                        <option value="">كل الحالات</option>
                        <option value="جديد">جديد</option>
                        <option value="قيد_المعالجة">قيد المعالجة</option>
                        <option value="في_الانتظار">في الانتظار</option>
                        <option value="محلول">محلول</option>
                        <option value="مغلق">مغلق</option>
                    </select>

                    <select id="filter-priority" class="ma-select">
                        <option value="">كل الأولويات</option>
                        <option value="عاجل">عاجل</option>
                        <option value="مهم">مهم</option>
                        <option value="عادي">عادي</option>
                    </select>

                    <select id="filter-category" class="ma-select">
                        <option value="">كل الفئات</option>
                        <option value="تأخير">تأخير</option>
                        <option value="ضياع">ضياع</option>
                        <option value="تلف">تلف</option>
                        <option value="منتج_خطأ">منتج خطأ</option>
                        <option value="تتبع">تتبع</option>
                        <option value="إرجاع">إرجاع</option>
                        <option value="توصيل">توصيل</option>
                        <option value="عام">عام</option>
                    </select>

                    <input type="text" id="filter-city" class="ma-input ma-input-sm" placeholder="المدينة">

                    <input type="date" id="filter-date-from" class="ma-input ma-input-sm">
                    <input type="date" id="filter-date-to" class="ma-input ma-input-sm">

                    <button id="btn-search" class="ma-btn ma-btn-primary">🔍 بحث</button>
                    <button id="btn-export" class="ma-btn ma-btn-secondary">📥 تصدير CSV</button>
                </div>
            </div>

            <!-- Complaints Table -->
            <div class="ma-card">
                <table class="ma-table" id="complaints-table">
                    <thead>
                        <tr>
                            <th data-sort="رقم التذكرة">التذكرة</th>
                            <th data-sort="التاريخ">التاريخ</th>
                            <th data-sort="الاسم">الاسم</th>
                            <th data-sort="المدينة">المدينة</th>
                            <th data-sort="الفئة">الفئة</th>
                            <th data-sort="الأولوية">الأولوية</th>
                            <th>الحالة</th>
                            <th>إجراء</th>
                        </tr>
                    </thead>
                    <tbody id="complaints-body">
                        <tr><td colspan="8" class="ma-loading">جاري التحميل...</td></tr>
                    </tbody>
                </table>

                <!-- Pagination -->
                <div class="ma-pagination" id="complaints-pagination"></div>
            </div>
        </div>

        <!-- Complaint Detail Modal -->
        <div class="ma-modal-overlay" id="complaint-modal" style="display:none;">
            <div class="ma-modal">
                <div class="ma-modal-header">
                    <h2 id="modal-ticket-id">تفاصيل الشكوى</h2>
                    <button class="ma-modal-close" id="modal-close">&times;</button>
                </div>
                <div class="ma-modal-body" id="modal-body">
                    <!-- Filled by JS -->
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Settings page
     */
    public function page_settings(): void {
        $sheets_id   = get_option('medafrica_sheets_id', '');
        $api_key     = get_option('medafrica_sheets_api_key', '');
        $phone_id    = get_option('medafrica_meta_phone_id', '');
        $meta_token  = get_option('medafrica_meta_token', '');
        $manager_num = get_option('medafrica_manager_number', '');
        $refresh     = get_option('medafrica_refresh_interval', '5');
        ?>
        <div class="wrap medafrica-wrap" dir="rtl">
            <h1 class="medafrica-title">⚙️ الإعدادات</h1>

            <?php if (isset($_GET['saved'])) : ?>
                <div class="ma-notice ma-notice-success">✅ تم حفظ الإعدادات بنجاح</div>
            <?php endif; ?>

            <form method="post" action="">
                <?php wp_nonce_field('medafrica_settings', 'medafrica_nonce'); ?>

                <!-- Google Sheets -->
                <div class="ma-card">
                    <h3>📊 Google Sheets</h3>
                    <div class="ma-form-group">
                        <label>معرف الجدول (Spreadsheet ID)</label>
                        <input type="text" name="medafrica_sheets_id" class="ma-input ma-input-full"
                               value="<?php echo esc_attr($sheets_id); ?>"
                               placeholder="1xxxxxxxxxx" dir="ltr">
                    </div>
                    <div class="ma-form-group">
                        <label>مفتاح API</label>
                        <input type="password" name="medafrica_sheets_api_key" class="ma-input ma-input-full"
                               value="<?php echo esc_attr($api_key); ?>"
                               placeholder="AIzaSy..." dir="ltr">
                    </div>
                    <button type="button" class="ma-btn ma-btn-sm ma-btn-test" data-service="sheets">
                        🔌 اختبار الاتصال
                    </button>
                    <span class="ma-test-result" id="test-sheets"></span>
                </div>

                <!-- WhatsApp / Meta -->
                <div class="ma-card">
                    <h3>💬 WhatsApp (Meta Cloud API)</h3>
                    <div class="ma-form-group">
                        <label>Phone Number ID</label>
                        <input type="text" name="medafrica_meta_phone_id" class="ma-input ma-input-full"
                               value="<?php echo esc_attr($phone_id); ?>"
                               placeholder="1234567890" dir="ltr">
                    </div>
                    <div class="ma-form-group">
                        <label>Access Token</label>
                        <input type="password" name="medafrica_meta_token" class="ma-input ma-input-full"
                               value="<?php echo esc_attr($meta_token); ?>"
                               placeholder="EAAxxxx..." dir="ltr">
                    </div>
                    <div class="ma-form-group">
                        <label>رقم واتساب المدير</label>
                        <input type="text" name="medafrica_manager_number" class="ma-input ma-input-full"
                               value="<?php echo esc_attr($manager_num); ?>"
                               placeholder="212600000000" dir="ltr">
                    </div>
                    <button type="button" class="ma-btn ma-btn-sm ma-btn-test" data-service="whatsapp">
                        🔌 اختبار الاتصال
                    </button>
                    <span class="ma-test-result" id="test-whatsapp"></span>
                </div>

                <!-- General Settings -->
                <div class="ma-card">
                    <h3>🔧 إعدادات عامة</h3>
                    <div class="ma-form-group">
                        <label>مدة التحديث التلقائي</label>
                        <select name="medafrica_refresh_interval" class="ma-select">
                            <option value="1" <?php selected($refresh, '1'); ?>>دقيقة واحدة</option>
                            <option value="3" <?php selected($refresh, '3'); ?>>3 دقائق</option>
                            <option value="5" <?php selected($refresh, '5'); ?>>5 دقائق</option>
                        </select>
                    </div>
                </div>

                <button type="submit" name="medafrica_save_settings" class="ma-btn ma-btn-primary ma-btn-lg">
                    💾 حفظ الإعدادات
                </button>
            </form>
        </div>
        <?php
    }

    /**
     * Handle settings form submission
     */
    public function handle_settings_save(): void {
        if (!isset($_POST['medafrica_save_settings'])) {
            return;
        }

        if (!check_admin_referer('medafrica_settings', 'medafrica_nonce')) {
            return;
        }

        if (!current_user_can('manage_options')) {
            return;
        }

        $fields = [
            'medafrica_sheets_id',
            'medafrica_sheets_api_key',
            'medafrica_meta_phone_id',
            'medafrica_meta_token',
            'medafrica_manager_number',
            'medafrica_refresh_interval',
        ];

        foreach ($fields as $field) {
            if (isset($_POST[$field])) {
                update_option($field, sanitize_text_field(wp_unslash($_POST[$field])));
            }
        }

        wp_safe_redirect(admin_url('admin.php?page=medafrica-settings&saved=1'));
        exit;
    }
}
