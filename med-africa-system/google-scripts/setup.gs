/**
 * Med Africa - Google Sheets Setup Script
 * Run runFullSetup() to initialize the spreadsheet
 */

function runFullSetup() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();

  setupComplaintsSheet(ss);
  setupStatsSheet(ss);

  SpreadsheetApp.flush();
  Logger.log('✅ Setup completed successfully!');
}

function setupComplaintsSheet(ss) {
  // Create or get the complaints sheet
  let sheet = ss.getSheetByName('الشكاوي');
  if (!sheet) {
    sheet = ss.insertSheet('الشكاوي');
  } else {
    sheet.clear();
  }

  // Define headers
  const headers = [
    'رقم التذكرة', 'التاريخ', 'الوقت', 'الاسم', 'اللقب',
    'المدينة', 'رقم الهاتف', 'رقم التتبع', 'النوع', 'الفئة',
    'الأولوية', 'الحالة', 'الوصف', 'المسؤول', 'ملاحظات'
  ];

  // Set headers
  const headerRange = sheet.getRange(1, 1, 1, headers.length);
  headerRange.setValues([headers]);

  // Style headers
  headerRange.setFontFamily('Cairo');
  headerRange.setFontWeight('bold');
  headerRange.setFontSize(11);
  headerRange.setBackground('#1D9E75');
  headerRange.setFontColor('#FFFFFF');
  headerRange.setHorizontalAlignment('center');
  headerRange.setVerticalAlignment('middle');
  headerRange.setWrap(true);

  // Freeze header row
  sheet.setFrozenRows(1);

  // Set RTL direction
  sheet.setRightToLeft(true);

  // Set column widths
  const widths = [120, 100, 80, 100, 100, 100, 130, 150, 80, 100, 80, 100, 250, 100, 200];
  widths.forEach((w, i) => sheet.setColumnWidth(i + 1, w));

  // Set font for entire sheet
  sheet.getRange('A:O').setFontFamily('Cairo');

  // --- Data Validation ---

  // Column K (11) - Priority: عاجل, مهم, عادي
  const priorityRule = SpreadsheetApp.newDataValidation()
    .requireValueInList(['عاجل', 'مهم', 'عادي'], true)
    .setAllowInvalid(false)
    .build();
  sheet.getRange('K2:K1000').setDataValidation(priorityRule);

  // Column L (12) - Status: جديد, قيد_المعالجة, في_الانتظار, محلول, مغلق
  const statusRule = SpreadsheetApp.newDataValidation()
    .requireValueInList(['جديد', 'قيد_المعالجة', 'في_الانتظار', 'محلول', 'مغلق'], true)
    .setAllowInvalid(false)
    .build();
  sheet.getRange('L2:L1000').setDataValidation(statusRule);

  // --- Conditional Formatting ---

  const range = sheet.getRange('A2:O1000');
  const rules = sheet.getConditionalFormatRules();

  // Priority = عاجل → red background
  const urgentRule = SpreadsheetApp.newConditionalFormatRule()
    .whenFormulaSatisfied('=$K2="عاجل"')
    .setBackground('#FEE2E2')
    .setRanges([range])
    .build();
  rules.push(urgentRule);

  // Priority = مهم → yellow background
  const importantRule = SpreadsheetApp.newConditionalFormatRule()
    .whenFormulaSatisfied('=$K2="مهم"')
    .setBackground('#FEF9C3')
    .setRanges([range])
    .build();
  rules.push(importantRule);

  // Status = محلول → green text
  const resolvedRule = SpreadsheetApp.newConditionalFormatRule()
    .whenFormulaSatisfied('=$L2="محلول"')
    .setFontColor('#16A34A')
    .setRanges([range])
    .build();
  rules.push(resolvedRule);

  sheet.setConditionalFormatRules(rules);

  Logger.log('✅ Complaints sheet created');
}

function setupStatsSheet(ss) {
  // Create or get the stats sheet
  let sheet = ss.getSheetByName('إحصائيات');
  if (!sheet) {
    sheet = ss.insertSheet('إحصائيات');
  } else {
    sheet.clear();
  }

  sheet.setRightToLeft(true);
  sheet.getRange('A:F').setFontFamily('Cairo');

  // Title
  sheet.getRange('A1').setValue('📊 إحصائيات Med Africa').setFontSize(16).setFontWeight('bold');
  sheet.getRange('A1:D1').merge();

  // --- KPI Section ---
  sheet.getRange('A3').setValue('المؤشرات الرئيسية').setFontSize(13).setFontWeight('bold');

  const kpis = [
    ['إجمالي الشكاوي', '=COUNTA(الشكاوي!A2:A)'],
    ['الشكاوي المفتوحة', '=COUNTIF(الشكاوي!L2:L,"جديد")+COUNTIF(الشكاوي!L2:L,"قيد_المعالجة")+COUNTIF(الشكاوي!L2:L,"في_الانتظار")'],
    ['الشكاوي المحلولة', '=COUNTIF(الشكاوي!L2:L,"محلول")+COUNTIF(الشكاوي!L2:L,"مغلق")'],
    ['الشكاوي العاجلة', '=COUNTIF(الشكاوي!K2:K,"عاجل")'],
    ['نسبة الحل', '=IF(COUNTA(الشكاوي!A2:A)>0, (COUNTIF(الشكاوي!L2:L,"محلول")+COUNTIF(الشكاوي!L2:L,"مغلق"))/COUNTA(الشكاوي!A2:A)*100, 0)']
  ];

  kpis.forEach((kpi, i) => {
    const row = 4 + i;
    sheet.getRange(row, 1).setValue(kpi[0]).setFontWeight('bold');
    sheet.getRange(row, 2).setFormula(kpi[1]).setFontSize(14).setFontColor('#1D9E75');
  });

  // --- Category Breakdown ---
  sheet.getRange('A10').setValue('التوزيع حسب الفئة').setFontSize(13).setFontWeight('bold');

  const categories = ['تأخير', 'ضياع', 'تلف', 'منتج_خطأ', 'تتبع', 'إرجاع', 'توصيل', 'عام'];
  categories.forEach((cat, i) => {
    const row = 11 + i;
    sheet.getRange(row, 1).setValue(cat);
    sheet.getRange(row, 2).setFormula(`=COUNTIF(الشكاوي!J2:J,"${cat}")`);
  });

  // --- Status Breakdown ---
  sheet.getRange('A20').setValue('التوزيع حسب الحالة').setFontSize(13).setFontWeight('bold');

  const statuses = ['جديد', 'قيد_المعالجة', 'في_الانتظار', 'محلول', 'مغلق'];
  statuses.forEach((status, i) => {
    const row = 21 + i;
    sheet.getRange(row, 1).setValue(status);
    sheet.getRange(row, 2).setFormula(`=COUNTIF(الشكاوي!L2:L,"${status}")`);
  });

  // --- Priority Breakdown ---
  sheet.getRange('A27').setValue('التوزيع حسب الأولوية').setFontSize(13).setFontWeight('bold');

  const priorities = ['عاجل', 'مهم', 'عادي'];
  priorities.forEach((priority, i) => {
    const row = 28 + i;
    sheet.getRange(row, 1).setValue(priority);
    sheet.getRange(row, 2).setFormula(`=COUNTIF(الشكاوي!K2:K,"${priority}")`);
  });

  // --- City Breakdown ---
  sheet.getRange('D3').setValue('التوزيع حسب المدينة').setFontSize(13).setFontWeight('bold');

  const cities = ['الدار البيضاء', 'الرباط', 'مراكش', 'فاس', 'طنجة', 'أكادير', 'مكناس', 'وجدة', 'القنيطرة', 'تطوان'];
  cities.forEach((city, i) => {
    const row = 4 + i;
    sheet.getRange(row, 4).setValue(city);
    sheet.getRange(row, 5).setFormula(`=COUNTIF(الشكاوي!F2:F,"${city}")`);
  });

  // Style
  sheet.setColumnWidth(1, 180);
  sheet.setColumnWidth(2, 100);
  sheet.setColumnWidth(4, 150);
  sheet.setColumnWidth(5, 100);

  sheet.setFrozenRows(1);

  Logger.log('✅ Stats sheet created');
}
