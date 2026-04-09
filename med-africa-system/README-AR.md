# 🟢 Med Africa — نظام إدارة شكاوي واتساب

نظام متكامل لإدارة شكاوي العملاء عبر واتساب لشركة **Med Africa** المتخصصة في توصيل منتجات Temu للمغرب.

## 📋 المكونات

| المكون | التقنية |
|--------|---------|
| واتساب | Meta Cloud API (مباشر) |
| الأتمتة | n8n (workflow واحد) |
| الذكاء الاصطناعي | OpenRouter → Claude 3.5 Sonnet |
| التخزين | Google Sheets API v4 |
| لوحة التحكم | إضافة WordPress (PHP 8.1+) |
| البنية التحتية | Docker + docker-compose |

---

## 1️⃣ إعداد Meta Cloud API

### إنشاء تطبيق Meta

1. اذهب إلى [developers.facebook.com](https://developers.facebook.com)
2. أنشئ تطبيق جديد → اختر **Business** كنوع
3. أضف منتج **WhatsApp** للتطبيق
4. من قسم **WhatsApp > Getting Started**:
   - انسخ **Phone Number ID**
   - انسخ **Temporary Access Token** (أو أنشئ System User Token دائم)

### إعداد Webhook

1. في قسم **WhatsApp > Configuration**
2. عنوان Callback URL:
   ```
   https://your-domain.com/webhook/whatsapp-webhook
   ```
3. **Verify Token**: `medafrica_secret_2024` (أو القيمة في ملف `.env`)
4. اشترك في الأحداث: `messages`

### الحصول على Access Token دائم

1. اذهب إلى **Business Settings > System Users**
2. أنشئ System User جديد
3. أعطِه صلاحية **whatsapp_business_messaging**
4. أنشئ Token واحفظه في `.env`

---

## 2️⃣ إعداد OpenRouter

1. سجّل في [openrouter.ai](https://openrouter.ai)
2. أنشئ API Key من لوحة التحكم
3. احفظ المفتاح في `.env` كـ `OPENROUTER_API_KEY`

---

## 3️⃣ تشغيل Docker

```bash
# انسخ ملف الإعدادات
cp .env.example .env

# عدّل القيم في .env بمعلوماتك الحقيقية
nano .env

# شغّل الخدمات
docker compose up -d

# تحقق من التشغيل
docker compose ps
```

n8n سيكون متاح على: `http://localhost:5678`

---

## 4️⃣ استيراد Workflow في n8n

1. افتح n8n على `http://localhost:5678`
2. سجّل الدخول بالبيانات المحددة في `.env`
3. اذهب إلى **Workflows > Import from File**
4. اختر ملف `n8n-workflows/med-africa-workflow.json`
5. **فعّل** الـ Workflow (زر Toggle في الأعلى)
6. تأكد أن الـ Webhook نشط من خلال رابط:
   ```
   https://your-domain.com/webhook/whatsapp-webhook
   ```

---

## 5️⃣ إعداد Google Sheets

### إنشاء مفتاح API

1. اذهب إلى [Google Cloud Console](https://console.cloud.google.com)
2. أنشئ مشروع جديد
3. فعّل **Google Sheets API**
4. أنشئ **API Key** من قسم Credentials
5. احفظه في `.env` كـ `GOOGLE_SHEETS_API_KEY`

### إنشاء الجدول

1. أنشئ Google Spreadsheet جديد
2. انسخ معرف الجدول من الرابط:
   ```
   https://docs.google.com/spreadsheets/d/[SPREADSHEET_ID]/edit
   ```
3. احفظه في `.env` كـ `GOOGLE_SHEETS_ID`

### تشغيل سكريبت الإعداد

1. في Google Sheets، اذهب إلى **Extensions > Apps Script**
2. الصق محتوى ملف `google-scripts/setup.gs`
3. شغّل الدالة `runFullSetup()`
4. وافق على الصلاحيات المطلوبة

---

## 6️⃣ تثبيت إضافة WordPress

1. انسخ مجلد `wordpress/med-africa-dashboard/` إلى:
   ```
   wp-content/plugins/med-africa-dashboard/
   ```
2. فعّل الإضافة من لوحة تحكم WordPress
3. اذهب إلى **Med Africa > الإعدادات** في القائمة الجانبية
4. أدخل:
   - معرف Google Sheets
   - مفتاح API
   - بيانات Meta WhatsApp
   - رقم واتساب المدير
5. اضغط **اختبار الاتصال** للتحقق
6. اضغط **حفظ الإعدادات**

---

## 7️⃣ اختبار النظام

### اختبار Webhook يدوياً

```bash
curl -X POST https://your-domain.com/webhook/whatsapp-webhook \
  -H "Content-Type: application/json" \
  -d '{
    "object": "whatsapp_business_account",
    "entry": [{
      "id": "123456",
      "changes": [{
        "value": {
          "messaging_product": "whatsapp",
          "metadata": {
            "display_phone_number": "212600000000",
            "phone_number_id": "123456"
          },
          "contacts": [{
            "profile": { "name": "أحمد" },
            "wa_id": "212600000001"
          }],
          "messages": [{
            "from": "212600000001",
            "id": "msg_001",
            "timestamp": "1704067200",
            "text": { "body": "السلام عليكم" },
            "type": "text"
          }]
        },
        "field": "messages"
      }]
    }]
  }'
```

### اختبار التحقق من Webhook

```bash
curl "https://your-domain.com/webhook/whatsapp-webhook?hub.mode=subscribe&hub.verify_token=medafrica_secret_2024&hub.challenge=test123"
```

يجب أن يرجع: `test123`

---

## 📁 هيكل الملفات

```
med-africa-system/
├── n8n-workflows/
│   └── med-africa-workflow.json        ← workflow واحد
├── google-scripts/
│   └── setup.gs                        ← سكريبت إعداد الجدول
├── wordpress/
│   └── med-africa-dashboard/
│       ├── med-africa-dashboard.php    ← ملف الإضافة الرئيسي
│       ├── includes/
│       │   ├── class-sheets-api.php    ← التواصل مع Google Sheets
│       │   ├── class-admin-pages.php   ← صفحات لوحة التحكم
│       │   └── class-rest-api.php      ← REST API endpoints
│       └── assets/
│           ├── css/style.css           ← أنماط RTL
│           └── js/app.js              ← JavaScript للوحة التحكم
├── .env.example                        ← نموذج متغيرات البيئة
├── docker-compose.yml                  ← تشغيل n8n + PostgreSQL
└── README-AR.md                        ← هذا الملف
```

---

## 🔄 كيف يعمل النظام

```
العميل يرسل رسالة واتساب
        ↓
Meta Cloud API → Webhook → n8n
        ↓
n8n يستخرج الرسالة ويحمّل الجلسة
        ↓
Claude AI (عبر OpenRouter) يرد بالدارجة المغربية
ويجمع البيانات خطوة بخطوة:
  الاسم → اللقب → المدينة → رقم التتبع → المشكلة
        ↓
يرسل الرد للعميل عبر واتساب
        ↓
عند اكتمال البيانات:
  ✅ يحفظ في Google Sheets
  ✅ يرسل تأكيد برقم التذكرة
  ✅ ينبه المدير إذا كانت عاجلة
        ↓
لوحة تحكم WordPress تعرض كل شيء
  📊 إحصائيات | 📋 قائمة الشكاوي | 🔍 بحث وفلترة
```

---

## ⚠️ ملاحظات مهمة

- **Access Token**: التوكن المؤقت من Meta يعمل 24 ساعة فقط. استخدم System User Token للإنتاج.
- **HTTPS**: يجب أن يكون الـ Webhook على HTTPS. استخدم Nginx reverse proxy أو Cloudflare Tunnel.
- **الجلسات**: تنتهي تلقائياً بعد 30 دقيقة من عدم النشاط.
- **Google Sheets**: للكتابة من n8n، تحتاج Service Account مع صلاحية Editor على الجدول.
- **النسخ الاحتياطي**: يُنصح بعمل نسخة احتياطية دورية من Google Sheets.
