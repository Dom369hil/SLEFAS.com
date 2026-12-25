<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireAdministrator();
require_once __DIR__ . '/../config/database.php';

$adminId = (int) $_SESSION['user_id'];
$adminName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Administrator';

function statisticalReportsEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function statisticalReportsInitials($name)
{
    $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) {
        return 'A';
    }

    $initials = mb_strtoupper(mb_substr($parts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($parts) > 1) {
        $initials .= mb_strtoupper(
            mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8'),
            'UTF-8'
        );
    }

    return $initials;
}

function statisticalReportsMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function statisticalReportsValidDate($value)
{
    if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);
    $dateErrors = DateTime::getLastErrors();

    return $date !== false
        && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function statisticalReportsQuantity($quantity)
{
    $formatted = number_format((float) $quantity, 8, '.', ',');
    return rtrim(rtrim($formatted, '0'), '.');
}

function statisticalReportsChange($current, $previous)
{
    $current = (float) $current;
    $previous = (float) $previous;

    if ($previous == 0.0) {
        if ($current > 0.0) {
            return ['type' => 'change', 'value' => 'New'];
        }

        return ['type' => 'change', 'value' => 0.0];
    }

    return ['type' => 'change', 'value' => (($current - $previous) / $previous) * 100];
}

function statisticalReportsDisplayCell($cell)
{
    $value = $cell['value'];
    switch ($cell['type'] ?? 'text') {
        case 'money':
            return statisticalReportsMoney($value);
        case 'count':
            return number_format((int) $value);
        case 'quantity':
            return statisticalReportsQuantity($value);
        case 'percent':
            return number_format((float) $value, 1) . '%';
        case 'change':
            if ($value === null) {
                return '—';
            }
            if (!is_numeric($value)) {
                return (string) $value;
            }
            $value = (float) $value;
            if ($value > 0) {
                return '+' . number_format($value, 1) . '%';
            }
            return number_format($value, 1) . '%';
        default:
            return (string) $value;
    }
}

function statisticalReportsXmlEscape($value)
{
    $cleanValue = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);
    return htmlspecialchars($cleanValue === null ? '' : $cleanValue, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function statisticalReportsExcelColumn($index)
{
    $column = '';
    $number = $index + 1;
    while ($number > 0) {
        $remainder = ($number - 1) % 26;
        $column = chr(65 + $remainder) . $column;
        $number = (int) (($number - $remainder - 1) / 26);
    }

    return $column;
}

function statisticalReportsExcelCell($reference, $cell)
{
    $type = $cell['type'] ?? 'text';
    $value = $cell['value'];
    $defaultStyles = [
        'money' => 1,
        'date' => 2,
        'percent' => 3,
        'change' => is_numeric($value) ? 3 : null,
    ];
    $styleIndex = $cell['style'] ?? ($defaultStyles[$type] ?? null);
    $style = $styleIndex === null ? '' : ' s="' . (int) $styleIndex . '"';

    if ($type === 'text' || $type === 'change' && !is_numeric($value) || $value === null) {
        return '<c r="' . $reference . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">'
            . statisticalReportsXmlEscape($value === null ? '—' : $value)
            . '</t></is></c>';
    }

    if ($type === 'date') {
        $date = new DateTimeImmutable((string) $value);
        $epoch = new DateTimeImmutable('1899-12-30');
        $value = (string) $epoch->diff($date)->days;
    } elseif ($type === 'count') {
        $value = (string) (int) $value;
    } elseif ($type === 'percent') {
        $value = number_format((float) $value / 100, 8, '.', '');
    } elseif ($type === 'change') {
        $value = number_format((float) $value / 100, 8, '.', '');
    } elseif ($type === 'quantity') {
        $value = number_format((float) $value, 8, '.', '');
    } else {
        $value = number_format((float) $value, 2, '.', '');
    }

    return '<c r="' . $reference . '"' . $style . '><v>'
        . statisticalReportsXmlEscape($value)
        . '</v></c>';
}

function statisticalReportsExcelWorkbook($report)
{
    $logoPath = __DIR__ . '/../assets/images/logo/horizontal-for-light-backgrounds.png';
    $logoBinary = file_get_contents($logoPath);
    if ($logoBinary === false) {
        throw new RuntimeException('SLEFAS Excel logo could not be read.');
    }

    $rows = [
        [
            ['value' => 'SLEFAS STATISTICAL REPORT', 'type' => 'text', 'style' => 4],
            ['value' => $report['title'], 'type' => 'text', 'style' => 4],
        ],
        [
            ['value' => 'Date range', 'type' => 'text'],
            ['value' => $report['range_label'], 'type' => 'text'],
        ],
        [
            ['value' => 'Generated', 'type' => 'text'],
            ['value' => $report['generated_date'], 'type' => 'date', 'style' => 2],
        ],
        [],
        [
            ['value' => 'Metric', 'type' => 'text', 'style' => 4],
            ['value' => 'Value', 'type' => 'text', 'style' => 4],
        ],
    ];

    foreach ($report['summary'] as $metric) {
        $rows[] = [
            ['value' => $metric['label'], 'type' => 'text'],
            ['value' => $metric['value'], 'type' => $metric['type']],
        ];
    }

    $rows[] = [];
    $tableHeaderRow = count($rows) + 1;
    $headerCells = [];
    foreach ($report['headers'] as $header) {
        $headerCells[] = ['value' => $header, 'type' => 'text', 'style' => 4];
    }
    $rows[] = $headerCells;
    foreach ($report['rows'] as $reportRow) {
        $rows[] = $reportRow;
    }

    $columnWidths = [];
    foreach ($report['headers'] as $index => $header) {
        $columnWidth = strlen((string) $header) + 5;
        foreach ($report['rows'] as $reportRow) {
            if (isset($reportRow[$index])) {
                $columnWidth = max(
                    $columnWidth,
                    strlen(statisticalReportsDisplayCell($reportRow[$index])) + 2
                );
            }
        }
        $columnWidths[] = min(40, max(14, $columnWidth));
    }

    $lastColumn = statisticalReportsExcelColumn(count($columnWidths) - 1);
    $sheetRows = '';
    foreach ($rows as $rowIndex => $row) {
        $rowNumber = $rowIndex + 1;
        $sheetRows .= '<row r="' . $rowNumber . '">';
        foreach ($row as $columnIndex => $cell) {
            $sheetRows .= statisticalReportsExcelCell(
                statisticalReportsExcelColumn($columnIndex) . $rowNumber,
                $cell
            );
        }
        $sheetRows .= '</row>';
    }

    $columnsXml = '';
    foreach ($columnWidths as $index => $width) {
        $column = $index + 1;
        $columnsXml .= '<col min="' . $column . '" max="' . $column . '" width="' . $width . '" customWidth="1"/>';
    }

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Statistical Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $lastColumn . max(1, count($rows)) . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $tableHeaderRow . '" topLeftCell="A' . ($tableHeaderRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/><cols>' . $columnsXml . '</cols>'
            . '<sheetData>' . $sheetRows . '</sheetData>'
            . '<autoFilter ref="A' . $tableHeaderRow . ':' . $lastColumn . max($tableHeaderRow, count($rows)) . '"/>'
            . '<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            . '<drawing r:id="rId1"/>'
            . '</worksheet>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3"><numFmt numFmtId="164" formatCode="&quot;GH₵&quot;#,##0.00"/>'
            . '<numFmt numFmtId="165" formatCode="0.0%"/><numFmt numFmtId="166" formatCode="dd mmm yyyy"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1B2A4A"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FFEAE7DE"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'xl/media/logo.png' => $logoBinary,
        'xl/drawings/drawing1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
            . '<xdr:ext cx="2857500" cy="809625"/>'
            . '<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="SLEFAS logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
            . '<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="2857500" cy="809625"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>',
        'xl/drawings/_rels/drawing1.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/logo.png"/>'
            . '</Relationships>',
        'xl/worksheets/_rels/sheet1.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>',
    ];

    if (!class_exists(PharData::class)) {
        throw new RuntimeException('The PHP PharData extension is required for Excel export.');
    }

    $temporaryBase = tempnam(sys_get_temp_dir(), 'slefas-admin-report-');
    if ($temporaryBase === false) {
        throw new RuntimeException('Could not allocate a temporary report file.');
    }
    unlink($temporaryBase);
    $archivePath = $temporaryBase . '.zip';

    try {
        $archive = new PharData($archivePath);
        foreach ($files as $path => $contents) {
            $archive->addFromString($path, $contents);
        }
        unset($archive);
        $binary = file_get_contents($archivePath);
        if ($binary === false) {
            throw new RuntimeException('Could not read the generated workbook.');
        }

        return $binary;
    } finally {
        if (is_file($archivePath)) {
            PharData::unlinkArchive($archivePath);
        }
    }
}

function statisticalReportsPdfHtml($report)
{
    $logoPath = __DIR__ . '/../assets/images/logo/horizontal-for-light-backgrounds.png';
    $logoBinary = file_get_contents($logoPath);
    if ($logoBinary === false) {
        throw new RuntimeException('SLEFAS report logo could not be read.');
    }
    $logoDataUri = 'data:image/png;base64,' . base64_encode($logoBinary);

    $html = '<!doctype html><html lang="en"><head><meta charset="UTF-8"><style>'
        . '@page{margin:28px 30px 38px}body{font-family:"DejaVu Sans",sans-serif;color:#1F2024;font-size:9px;line-height:1.45}'
        . '.pdf-brand{display:block;width:150px;height:auto}'
        . 'h1{color:#1B2A4A;font-size:20px;margin:17px 0 5px}h2{color:#1B2A4A;border-bottom:1px solid #E8E2D2;font-size:12px;margin:20px 0 8px;padding-bottom:5px}'
        . '.muted{color:#686a70}.meta{border-collapse:collapse;margin:10px 0 16px;width:100%}.meta td{padding:7px;border:1px solid #EAE7DE}'
        . '.metrics{border-collapse:collapse;margin:10px 0 18px;width:100%}.metrics td{background:#F9F5E9;padding:9px;border:1px solid #EAE7DE;width:33%}.metrics strong{color:#1B2A4A;display:block;font-size:12px;margin-top:3px}'
        . 'table.data{border-collapse:collapse;width:100%;margin:7px 0 15px}table.data th{background:#1B2A4A;color:#fff;text-align:left;padding:7px 6px;font-size:8px}table.data td{border-bottom:1px solid #EAE7DE;padding:6px;vertical-align:top}table.data tr:nth-child(even) td{background:#FBFAF7}'
        . '.right{text-align:right}.footer{position:fixed;bottom:-24px;left:0;right:0;border-top:1px solid #EAE7DE;padding-top:6px;color:#777;font-size:8px}'
        . '</style></head><body>';
    $html .= '<div><img class="pdf-brand" src="' . statisticalReportsEscape($logoDataUri) . '" alt="SLEFAS"></div>'
        . '<h1>' . statisticalReportsEscape($report['title']) . '</h1>'
        . '<p class="muted">Aggregated student statistics · ' . statisticalReportsEscape($report['range_label']) . '</p>'
        . '<table class="meta"><tr><td><strong>Selected date range</strong><br>' . statisticalReportsEscape($report['range_label']) . '</td>'
        . '<td><strong>Report generated</strong><br>' . statisticalReportsEscape($report['generated_label']) . '</td></tr></table>'
        . '<h2>Summary</h2><table class="metrics">';

    foreach (array_chunk($report['summary'], 3) as $metricRow) {
        $html .= '<tr>';
        foreach ($metricRow as $metric) {
            $html .= '<td>' . statisticalReportsEscape($metric['label']) . '<strong>'
                . statisticalReportsEscape(statisticalReportsDisplayCell($metric))
                . '</strong></td>';
        }
        while (count($metricRow) < 3) {
            $html .= '<td></td>';
            $metricRow[] = null;
        }
        $html .= '</tr>';
    }

    $html .= '</table><h2>' . statisticalReportsEscape($report['section_title']) . '</h2>'
        . '<table class="data"><thead><tr>';
    foreach ($report['headers'] as $header) {
        $html .= '<th>' . statisticalReportsEscape($header) . '</th>';
    }
    $html .= '</tr></thead><tbody>';

    if (!$report['rows']) {
        $html .= '<tr><td colspan="' . count($report['headers']) . '">No records were found for the selected date range.</td></tr>';
    } else {
        foreach ($report['rows'] as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>' . statisticalReportsEscape(statisticalReportsDisplayCell($cell)) . '</td>';
            }
            $html .= '</tr>';
        }
    }

    return $html . '</tbody></table><div class="footer">SLEFAS · Aggregated student statistics only</div></body></html>';
}

$reportTypes = [
    'student_participation' => 'Student Participation Report',
    'item_analysis' => 'Item Analysis Report',
    'expenditure_analysis' => 'Expenditure Analysis Report',
    'category_analysis' => 'Category Analysis Report',
    'monthly_comparison' => 'Monthly Comparison Report',
];
$today = new DateTimeImmutable('today');
$todayString = $today->format('Y-m-d');
$defaultStart = $today->setDate((int) $today->format('Y'), 1, 1)->format('Y-m-d');
$invalidReportType = isset($_GET['report_type']) && !is_string($_GET['report_type']);
$reportType = isset($_GET['report_type']) && is_string($_GET['report_type'])
    ? $_GET['report_type']
    : 'student_participation';
$startInput = isset($_GET['start_date']) && is_string($_GET['start_date'])
    ? $_GET['start_date']
    : $defaultStart;
$endInput = isset($_GET['end_date']) && is_string($_GET['end_date'])
    ? $_GET['end_date']
    : $todayString;
$invalidDownloadFormat = isset($_GET['format']) && !is_string($_GET['format']);
$downloadFormat = isset($_GET['format']) && is_string($_GET['format'])
    ? $_GET['format']
    : '';
$errors = [];
$reportError = false;
$report = null;
$startDate = null;
$endDate = null;

if ($invalidReportType || !isset($reportTypes[$reportType])) {
    $errors[] = 'Choose a valid report type.';
    $reportType = 'student_participation';
}
if ($invalidDownloadFormat || ($downloadFormat !== '' && !in_array($downloadFormat, ['pdf', 'excel'], true))) {
    $errors[] = 'Choose a valid download format.';
}
if (
    (isset($_GET['start_date']) && !is_string($_GET['start_date']))
    || (isset($_GET['end_date']) && !is_string($_GET['end_date']))
) {
    $errors[] = 'Enter valid start and end dates.';
}

if (!statisticalReportsValidDate($startInput) || !statisticalReportsValidDate($endInput)) {
    $errors[] = 'Enter valid calendar dates for the report range.';
} else {
    $startDate = new DateTimeImmutable($startInput);
    $endDate = new DateTimeImmutable($endInput);
    if ($startInput > $endInput) {
        $errors[] = 'The start date must be on or before the end date.';
    }
    if ($endInput > $todayString) {
        $errors[] = 'The end date cannot be in the future.';
    }
    if ($endDate > $startDate->modify('+10 years')) {
        $errors[] = 'Choose a date range no longer than 10 years.';
    }
}

$rangeLabel = $startDate && $endDate
    ? $startDate->format('M j, Y') . ' – ' . $endDate->format('M j, Y')
    : 'Invalid date range';
$generatedDate = new DateTimeImmutable();
$reportTitle = $reportTypes[$reportType];

if (!$errors) {
    try {
        $endExclusive = $endDate->modify('+1 day')->format('Y-m-d');
        $startString = $startDate->format('Y-m-d');
        $rangeParams = [
            'start_date' => $startString,
            'end_date' => $endExclusive,
        ];
        $summary = [];
        $headers = [];
        $rows = [];
        $sectionTitle = 'Report details';

        if ($reportType === 'student_participation') {
            $participationQuery = $pdo->prepare(
                "SELECT COUNT(*) AS registered_students,
                        COALESCE(SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END), 0) AS active_students
                 FROM users
                 WHERE role = 'student'
                   AND created_at >= :start_date
                   AND created_at < :end_date"
            );
            $participationQuery->execute($rangeParams);
            $participation = $participationQuery->fetch(PDO::FETCH_ASSOC) ?: [
                'registered_students' => 0,
                'active_students' => 0,
            ];

            $registrationQuery = $pdo->prepare(
                "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month_key,
                        COUNT(*) AS registrations
                 FROM users
                 WHERE role = 'student'
                   AND created_at >= :start_date
                   AND created_at < :end_date
                 GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                 ORDER BY month_key ASC"
            );
            $registrationQuery->execute($rangeParams);
            $registrationsByMonth = [];
            foreach ($registrationQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $registrationsByMonth[$row['month_key']] = (int) $row['registrations'];
            }

            $summary = [
                ['label' => 'Registered students in selected range', 'value' => (int) $participation['registered_students'], 'type' => 'count'],
                ['label' => 'Active students in selected range', 'value' => (int) $participation['active_students'], 'type' => 'count'],
            ];
            $headers = ['Month', 'New Registrations'];
            $firstMonth = $startDate->modify('first day of this month');
            $lastMonth = $endDate->modify('first day of this month');
            for ($month = $firstMonth; $month <= $lastMonth; $month = $month->modify('+1 month')) {
                $key = $month->format('Y-m');
                $rows[] = [
                    ['value' => $month->format('F Y'), 'type' => 'text'],
                    ['value' => $registrationsByMonth[$key] ?? 0, 'type' => 'count'],
                ];
            }
            $sectionTitle = 'Monthly student registrations';
        } elseif ($reportType === 'item_analysis' || $reportType === 'expenditure_analysis') {
            $expenseSummaryQuery = $pdo->prepare(
                'SELECT COUNT(*) AS transaction_count,
                        COALESCE(SUM(e.total_amount), 0) AS total_expenditure,
                        COUNT(DISTINCT NULLIF(LOWER(TRIM(e.item_name)), \'\')) AS unique_items
                 FROM expenses e
                 INNER JOIN users u ON u.user_id = e.user_id
                 WHERE u.role = \'student\'
                   AND e.expense_date >= :start_date
                   AND e.expense_date < :end_date'
            );
            $expenseSummaryQuery->execute($rangeParams);
            $expenseSummary = $expenseSummaryQuery->fetch(PDO::FETCH_ASSOC) ?: [
                'transaction_count' => 0,
                'total_expenditure' => 0,
                'unique_items' => 0,
            ];

            $orderColumn = $reportType === 'item_analysis' ? 'transaction_count' : 'total_expenditure';
            $itemsQuery = $pdo->prepare(
                "SELECT LOWER(TRIM(e.item_name)) AS normalized_name,
                        MIN(BINARY TRIM(e.item_name)) AS item_name,
                        COUNT(*) AS transaction_count,
                        COALESCE(SUM(e.quantity), 0) AS total_quantity,
                        COALESCE(SUM(e.total_amount), 0) AS total_expenditure
                 FROM expenses e
                 INNER JOIN users u ON u.user_id = e.user_id
                 WHERE u.role = 'student'
                   AND e.expense_date >= :start_date
                   AND e.expense_date < :end_date
                   AND NULLIF(TRIM(e.item_name), '') IS NOT NULL
                 GROUP BY LOWER(TRIM(e.item_name))
                 ORDER BY {$orderColumn} DESC, normalized_name ASC
                 LIMIT 10"
            );
            $itemsQuery->execute($rangeParams);
            $items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);

            if ($reportType === 'item_analysis') {
                $summary = [
                    ['label' => 'Unique items recorded', 'value' => (int) $expenseSummary['unique_items'], 'type' => 'count'],
                    ['label' => 'Purchase transactions', 'value' => (int) $expenseSummary['transaction_count'], 'type' => 'count'],
                    ['label' => 'Most frequently purchased', 'value' => $items[0]['item_name'] ?? 'No items in range', 'type' => 'text'],
                ];
                $headers = ['Rank', 'Item Name', 'Purchase Frequency', 'Total Quantity Purchased'];
                foreach ($items as $index => $item) {
                    $rows[] = [
                        ['value' => $index + 1, 'type' => 'count'],
                        ['value' => $item['item_name'], 'type' => 'text'],
                        ['value' => (int) $item['transaction_count'], 'type' => 'count'],
                        ['value' => (float) $item['total_quantity'], 'type' => 'quantity'],
                    ];
                }
                $sectionTitle = 'Top items by purchase frequency';
            } else {
                $summary = [
                    ['label' => 'Total expenditure', 'value' => (float) $expenseSummary['total_expenditure'], 'type' => 'money'],
                    ['label' => 'Expense transactions', 'value' => (int) $expenseSummary['transaction_count'], 'type' => 'count'],
                    ['label' => 'Highest-spending item', 'value' => $items[0]['item_name'] ?? 'No items in range', 'type' => 'text'],
                ];
                $headers = ['Rank', 'Item Name', 'Number of Transactions', 'Total Expenditure'];
                foreach ($items as $index => $item) {
                    $rows[] = [
                        ['value' => $index + 1, 'type' => 'count'],
                        ['value' => $item['item_name'], 'type' => 'text'],
                        ['value' => (int) $item['transaction_count'], 'type' => 'count'],
                        ['value' => (float) $item['total_expenditure'], 'type' => 'money'],
                    ];
                }
                $sectionTitle = 'Top items by total expenditure';
            }
        } elseif ($reportType === 'category_analysis') {
            $categoryTotalsQuery = $pdo->prepare(
                'SELECT COALESCE(SUM(e.total_amount), 0) AS total_expenditure,
                        COUNT(*) AS transaction_count
                 FROM expenses e
                 INNER JOIN users u ON u.user_id = e.user_id
                 WHERE u.role = \'student\'
                   AND e.expense_date >= :start_date
                   AND e.expense_date < :end_date'
            );
            $categoryTotalsQuery->execute($rangeParams);
            $totals = $categoryTotalsQuery->fetch(PDO::FETCH_ASSOC) ?: [
                'total_expenditure' => 0,
                'transaction_count' => 0,
            ];
            $categoryQuery = $pdo->prepare(
                "SELECT c.category_id,
                        c.category_name,
                        COALESCE(student_totals.transaction_count, 0) AS transaction_count,
                        COALESCE(student_totals.total_expenditure, 0) AS total_expenditure
                 FROM categories c
                 LEFT JOIN (
                     SELECT e.category_id,
                            COUNT(*) AS transaction_count,
                            COALESCE(SUM(e.total_amount), 0) AS total_expenditure
                     FROM expenses e
                     INNER JOIN users u ON u.user_id = e.user_id
                     WHERE u.role = 'student'
                       AND e.expense_date >= :start_date
                       AND e.expense_date < :end_date
                     GROUP BY e.category_id
                 ) AS student_totals ON student_totals.category_id = c.category_id
                 ORDER BY total_expenditure DESC, c.category_name ASC"
            );
            $categoryQuery->execute($rangeParams);
            $categories = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);
            $highestCategory = null;
            $categoryCells = [];
            foreach ($categories as $category) {
                $categoryTotal = (float) $category['total_expenditure'];
                $share = (float) $totals['total_expenditure'] > 0
                    ? ($categoryTotal / (float) $totals['total_expenditure']) * 100
                    : 0.0;
                if ($highestCategory === null && (int) $category['transaction_count'] > 0) {
                    $highestCategory = $category;
                }
                $categoryCells[] = [
                    ['value' => $category['category_name'], 'type' => 'text'],
                    ['value' => (int) $category['transaction_count'], 'type' => 'count'],
                    ['value' => $categoryTotal, 'type' => 'money'],
                    ['value' => $share, 'type' => 'percent'],
                ];
            }
            $summary = [
                ['label' => 'Total expenditure', 'value' => (float) $totals['total_expenditure'], 'type' => 'money'],
                ['label' => 'Expense transactions', 'value' => (int) $totals['transaction_count'], 'type' => 'count'],
                ['label' => 'Highest-spending category', 'value' => $highestCategory['category_name'] ?? 'No spending in range', 'type' => 'text'],
            ];
            $headers = ['Category', 'Number of Transactions', 'Total Expenditure', 'Percentage Contribution'];
            foreach ($categoryCells as $index => $categoryRow) {
                array_unshift($categoryRow, ['value' => $index + 1, 'type' => 'count']);
                $rows[] = $categoryRow;
            }
            array_unshift($headers, 'Rank');
            $sectionTitle = 'Expenditure by category';
        } else {
            $monthlyQuery = $pdo->prepare(
                "SELECT DATE_FORMAT(e.expense_date, '%Y-%m') AS month_key,
                        COUNT(*) AS transaction_count,
                        COALESCE(SUM(e.total_amount), 0) AS monthly_total
                 FROM expenses e
                 INNER JOIN users u ON u.user_id = e.user_id
                 WHERE u.role = 'student'
                   AND e.expense_date >= :start_date
                   AND e.expense_date < :end_date
                 GROUP BY DATE_FORMAT(e.expense_date, '%Y-%m')
                 ORDER BY month_key ASC"
            );
            $monthlyQuery->execute($rangeParams);
            $monthlyTotals = [];
            foreach ($monthlyQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $monthlyTotals[$row['month_key']] = [
                    'total' => (float) $row['monthly_total'],
                    'transactions' => (int) $row['transaction_count'],
                ];
            }

            $headers = ['Month', 'Monthly Total Expenditure', 'Number of Transactions', 'Percentage Change'];
            $previousTotal = null;
            $overallExpenditure = 0.0;
            $overallTransactions = 0;
            $firstMonth = $startDate->modify('first day of this month');
            $lastMonth = $endDate->modify('first day of this month');
            for ($month = $firstMonth; $month <= $lastMonth; $month = $month->modify('+1 month')) {
                $monthKey = $month->format('Y-m');
                $monthData = $monthlyTotals[$monthKey] ?? [
                    'total' => 0.0,
                    'transactions' => 0,
                ];
                $change = $previousTotal === null
                    ? ['type' => 'change', 'value' => null]
                    : statisticalReportsChange($monthData['total'], $previousTotal);
                $rows[] = [
                    ['value' => $month->format('F Y'), 'type' => 'text'],
                    ['value' => $monthData['total'], 'type' => 'money'],
                    ['value' => $monthData['transactions'], 'type' => 'count'],
                    $change,
                ];
                $previousTotal = $monthData['total'];
                $overallExpenditure += $monthData['total'];
                $overallTransactions += $monthData['transactions'];
            }
            $summary = [
                ['label' => 'Total expenditure in range', 'value' => $overallExpenditure, 'type' => 'money'],
                ['label' => 'Expense transactions', 'value' => $overallTransactions, 'type' => 'count'],
            ];
            $sectionTitle = 'Monthly expenditure and change';
        }

        $report = [
            'type' => $reportType,
            'title' => $reportTitle,
            'range_label' => $rangeLabel,
            'start_date' => $startString,
            'end_date' => $endDate->format('Y-m-d'),
            'generated_date' => $generatedDate->format('Y-m-d'),
            'generated_label' => $generatedDate->format('F j, Y'),
            'summary' => $summary,
            'section_title' => $sectionTitle,
            'headers' => $headers,
            'rows' => $rows,
        ];
    } catch (PDOException $exception) {
        error_log('SLEFAS statistical report query failed: ' . $exception->getMessage());
        $reportError = true;
        $errors[] = 'Report data could not be loaded. Please try again later.';
    }
}

if ($downloadFormat !== '' && !$errors && !$reportError && $report !== null) {
    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($reportType));
    $fileBase = 'slefas-' . trim($slug, '-') . '-' . date('Ymd');

    if ($downloadFormat === 'pdf') {
        $autoloadPath = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoloadPath)) {
            http_response_code(500);
            exit('PDF export is unavailable. Install the project Composer dependencies first.');
        }

        require_once $autoloadPath;
        try {
            $options = new \Dompdf\Options();
            $options->setDefaultFont('DejaVu Sans');
            $options->setIsRemoteEnabled(false);
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml(statisticalReportsPdfHtml($report), 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $pdf = $dompdf->output();
        } catch (Exception $exception) {
            error_log('SLEFAS statistical PDF export failed: ' . $exception->getMessage());
            http_response_code(500);
            exit('PDF generation failed. Please try again later.');
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fileBase . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdf;
        exit;
    }

    try {
        $workbook = statisticalReportsExcelWorkbook($report);
    } catch (PharException | RuntimeException $exception) {
        error_log('SLEFAS statistical Excel export failed: ' . $exception->getMessage());
        http_response_code(500);
        exit('Excel generation failed. Verify that the PHP PharData extension is enabled and try again.');
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.xlsx"');
    header('Content-Length: ' . strlen($workbook));
    header('Cache-Control: private, no-store, max-age=0');
    echo $workbook;
    exit;
}

$adminInitials = statisticalReportsInitials($adminName);
$exportBaseQuery = $report !== null && !$errors
    ? http_build_query([
        'report_type' => $reportType,
        'start_date' => $startDate->format('Y-m-d'),
        'end_date' => $endDate->format('Y-m-d'),
    ], '', '&', PHP_QUERY_RFC3986)
    : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F8F7F4">
    <link rel="icon" type="image/png" sizes="16x16" href="../assets/images/logo/favicon-16x16.png" data-favicon-light="../assets/images/logo/favicon-16x16.png" data-favicon-dark="../assets/images/logo/favicon-dark-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/images/logo/favicon-32x32.png" data-favicon-light="../assets/images/logo/favicon-32x32.png" data-favicon-dark="../assets/images/logo/favicon-dark-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/images/logo/apple-touch-icon.png">
    <title>Statistical Reports | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/statistical-reports.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/statistical-reports.js" defer></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar" id="sidebar" aria-label="Administrator navigation">
            <a class="brand" href="dashboard.php" aria-label="SLEFAS administrator dashboard">
                <img class="slefas-logo brand-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS">
            </a>
            <p class="nav-caption">ADMINISTRATION</p>
            <nav class="main-nav">
                <a class="nav-link" href="dashboard.php"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg><span>Dashboard</span></a>
                <a class="nav-link" href="student-statistics.php"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3.5 20c.5-4 2.5-6 5.5-6s5 2 5.5 6M16 5.5a3 3 0 0 1 0 5M17 14c2.2.5 3.5 2.5 3.5 5"/></svg><span>Student Statistics</span></a>
                <a class="nav-link" href="item-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7.5h14M5 12h14M5 16.5h14"/><circle cx="8" cy="7.5" r="1"/><circle cx="8" cy="12" r="1"/><circle cx="8" cy="16.5" r="1"/></svg><span>Item Analysis</span></a>
                <a class="nav-link" href="expenditure-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><path d="m7 15 4-4 3 2 5-6"/></svg><span>Expenditure Analysis</span></a>
                <a class="nav-link" href="category-analysis.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><rect x="7" y="12" width="3" height="7"/><rect x="12" y="8" width="3" height="11"/><rect x="17" y="10" width="3" height="9"/></svg><span>Category Analysis</span></a>
                <a class="nav-link" href="monthly-comparison.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16V9.5M12 16V5.5M17.5 16v-4"/><path d="m5 7 6-3 5 4 3-2"/></svg><span>Monthly Comparison</span></a>
                <a class="nav-link active" href="statistical-reports.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg><span>Statistical Reports</span></a>
            </nav>
            <div class="sidebar-bottom">
                <a class="nav-link logout-link" href="../logout.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10"/><path d="M14 8l4 4-4 4M18 12H9"/></svg><span>Logout</span></a>
            </div>
        </aside>
        <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
        <main class="main-content">
            <header class="topbar">
                <button class="icon-button menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5h16M4 12h16M4 17.5h16"/></svg></button>
                <div class="topbar-date"><?= date('l, d F Y') ?></div>
                <div class="topbar-actions">
                    <button class="icon-button theme-toggle" id="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme" aria-pressed="false"><svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l-1.42 1.42m11.3-11.3 1.42-1.42"/></svg><svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.2 15.2A8.5 8.5 0 0 1 8.8 3.8 8.5 8.5 0 1 0 20.2 15.2Z"/></svg></button>
                    <div class="header-user"><span class="avatar"><?= statisticalReportsEscape($adminInitials) ?></span><span class="header-user-name"><?= statisticalReportsEscape($adminName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content admin-dashboard-content statistical-reports-content">
                <section class="page-heading">
                    <div><p class="eyebrow">ADMINISTRATOR REPORTS</p><h1>Statistical Reports</h1><p class="page-subtitle">Generate reports showing aggregated student expenditure patterns and system participation.</p></div>
                </section>

                <?php if ($errors): ?>
                    <div class="statistical-report-message" role="alert">
                        <?php foreach (array_unique($errors) as $error): ?><p><?= statisticalReportsEscape($error) ?></p><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <section class="panel statistical-generator-panel" aria-labelledby="statistical-generator-title">
                    <div class="section-heading statistical-generator-heading">
                        <div><p class="eyebrow">BUILD A REPORT</p><h2 id="statistical-generator-title">Report selection and filters</h2><p class="statistical-generator-intro">Choose an aggregated report and date range to preview or export.</p></div>
                        <span class="statistical-report-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg></span>
                    </div>
                    <form id="statistical-report-form" class="statistical-report-form" action="statistical-reports.php" method="get">
                        <div class="statistical-report-field report-type-field">
                            <label for="report-type">Report type</label>
                            <select id="report-type" name="report_type" required>
                                <?php foreach ($reportTypes as $typeValue => $typeLabel): ?>
                                    <option value="<?= statisticalReportsEscape($typeValue) ?>" <?= $reportType === $typeValue ? 'selected' : '' ?>><?= statisticalReportsEscape($typeLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="statistical-report-field">
                            <label for="start-date">Start date</label>
                            <input id="start-date" name="start_date" type="date" value="<?= statisticalReportsEscape($startInput) ?>" max="<?= statisticalReportsEscape($todayString) ?>" required>
                        </div>
                        <div class="statistical-report-field">
                            <label for="end-date">End date</label>
                            <input id="end-date" name="end_date" type="date" value="<?= statisticalReportsEscape($endInput) ?>" max="<?= statisticalReportsEscape($todayString) ?>" required>
                        </div>
                        <div class="statistical-report-actions">
                            <button class="primary-button" type="submit">Generate Preview</button>
                        </div>
                    </form>
                    <p class="statistical-filter-note">Dates are inclusive; reports can cover up to 10 years. Financial reports include student expense aggregates only.</p>
                </section>

                <?php if ($report !== null && !$errors && !$reportError): ?>
                    <section class="panel statistical-preview-panel" aria-labelledby="statistical-preview-title">
                        <div class="section-heading statistical-preview-heading">
                            <div><p class="eyebrow">REPORT PREVIEW</p><h2 id="statistical-preview-title"><?= statisticalReportsEscape($report['title']) ?></h2></div>
                            <div class="statistical-export-actions">
                                <a class="secondary-button statistical-export-button" href="statistical-reports.php?<?= statisticalReportsEscape($exportBaseQuery . '&format=pdf') ?>">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h4"/></svg><span>Download PDF</span>
                                </a>
                                <a class="primary-button statistical-export-button" href="statistical-reports.php?<?= statisticalReportsEscape($exportBaseQuery . '&format=excel') ?>">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M4 20h16"/></svg><span>Download Excel</span>
                                </a>
                            </div>
                        </div>

                        <article class="statistical-report-document">
                            <header class="statistical-document-header">
                                <div class="statistical-document-brand"><img class="slefas-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS"></div>
                                <div><span class="statistical-document-label">Selected date range</span><strong><?= statisticalReportsEscape($report['range_label']) ?></strong></div>
                                <div><span class="statistical-document-label">Report generated</span><strong><?= statisticalReportsEscape($report['generated_label']) ?></strong></div>
                            </header>
                            <div class="statistical-metrics">
                                <?php foreach ($report['summary'] as $metric): ?>
                                    <article><span><?= statisticalReportsEscape($metric['label']) ?></span><strong><?= statisticalReportsEscape(statisticalReportsDisplayCell($metric)) ?></strong></article>
                                <?php endforeach; ?>
                            </div>
                            <section class="statistical-preview-table-section">
                                <div class="statistical-preview-section-heading"><div><p class="eyebrow">AGGREGATED DATA</p><h3><?= statisticalReportsEscape($report['section_title']) ?></h3></div><span class="statistical-row-count"><?= number_format(count($report['rows'])) ?> rows</span></div>
                                <?php if ($report['rows']): ?>
                                    <div class="statistical-table-scroll" role="region" aria-label="<?= statisticalReportsEscape($report['section_title']) ?> table" tabindex="0">
                                        <table class="statistical-report-table">
                                            <thead><tr><?php foreach ($report['headers'] as $header): ?><th scope="col"><?= statisticalReportsEscape($header) ?></th><?php endforeach; ?></tr></thead>
                                            <tbody>
                                                <?php foreach (array_slice($report['rows'], 0, 25) as $row): ?>
                                                    <tr><?php foreach ($row as $cell): ?><td><?= statisticalReportsEscape(statisticalReportsDisplayCell($cell)) ?></td><?php endforeach; ?></tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <?php if (count($report['rows']) > 25): ?><p class="statistical-preview-note">Preview shows 25 of <?= number_format(count($report['rows'])) ?> rows. Downloads include the complete aggregated report.</p><?php endif; ?>
                                <?php else: ?>
                                    <div class="statistical-empty-state" role="status"><p>No records were found for the selected date range.</p><span>The export will contain the report summary and an empty detail table.</span></div>
                                <?php endif; ?>
                            </section>
                            <footer class="statistical-document-footer"><span>GH₵ amounts · SLEFAS administrator report</span><span>Aggregated student data only</span></footer>
                        </article>
                    </section>
                <?php endif; ?>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Statistical reports · Aggregated data only</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
