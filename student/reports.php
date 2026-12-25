<?php

require_once __DIR__ . '/../includes/auth.php';
slefasRequireStudent();
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Student';

function reportsEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function reportsXmlEscape($value)
{
    $cleanValue = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);
    return htmlspecialchars($cleanValue === null ? '' : $cleanValue, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function reportsMoney($amount)
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function reportsValidDate($value)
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

function reportsDateLabel($date)
{
    return date('M j, Y', strtotime((string) $date));
}

function reportsExcelColumn($index)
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

function reportsExcelCell($reference, $value, $type = 'String', $style = null)
{
    $styleAttribute = $style === null ? '' : ' s="' . (int) $style . '"';
    if ($type === 'String') {
        return '<c r="' . $reference . '" t="inlineStr"' . $styleAttribute . '><is><t xml:space="preserve">'
            . reportsXmlEscape($value)
            . '</t></is></c>';
    }

    if ($type === 'Date') {
        $date = new DateTimeImmutable((string) $value);
        $epoch = new DateTimeImmutable('1899-12-30');
        $value = (string) $epoch->diff($date)->days;
    } elseif ($type === 'Integer') {
        $value = (string) (int) $value;
    } else {
        $value = number_format((float) $value, 2, '.', '');
    }

    return '<c r="' . $reference . '"' . $styleAttribute . '><v>'
        . reportsXmlEscape($value)
        . '</v></c>';
}

function reportsExcelRow($cells, $rowNumber)
{
    $xml = '<row r="' . (int) $rowNumber . '">';
    foreach ($cells as $columnIndex => $cell) {
        $xml .= reportsExcelCell(
            reportsExcelColumn($columnIndex) . $rowNumber,
            $cell['value'],
            $cell['type'] ?? 'String',
            $cell['style'] ?? null
        );
    }

    return $xml . '</row>';
}

function reportsExcelSheet($name, $widths, $rows, $autoFilter = false, $includeLogo = false)
{
    $lastColumn = reportsExcelColumn(count($widths) - 1);
    $lastRow = max(1, count($rows));
    $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ($includeLogo ? ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"' : '')
        . '>'
        . '<dimension ref="A1:' . $lastColumn . $lastRow . '"/>'
        . '<sheetViews><sheetView workbookViewId="0">'
        . ($autoFilter ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '')
        . '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="18"/><cols>';

    foreach ($widths as $index => $width) {
        $column = $index + 1;
        $xml .= '<col min="' . $column . '" max="' . $column . '" width="' . (int) $width . '" customWidth="1"/>';
    }

    $xml .= '</cols><sheetData>';
    foreach ($rows as $index => $cells) {
        $xml .= reportsExcelRow($cells, $index + 1);
    }
    $xml .= '</sheetData>';
    if ($autoFilter && $lastRow > 1) {
        $xml .= '<autoFilter ref="A1:' . $lastColumn . $lastRow . '"/>';
    }

    $xml .= '<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>';
    if ($includeLogo) {
        $xml .= '<drawing r:id="rId1"/>';
    }

    return $xml . '</worksheet>';
}

function reportsExcelHeader($labels)
{
    $cells = [];
    foreach ($labels as $label) {
        $cells[] = ['value' => $label, 'type' => 'String', 'style' => 4];
    }

    return $cells;
}

function reportsExcelWorkbook($report)
{
    $logoPath = __DIR__ . '/../assets/images/logo/horizontal-for-light-backgrounds.png';
    $logoBinary = file_get_contents($logoPath);
    if ($logoBinary === false) {
        throw new RuntimeException('SLEFAS Excel logo could not be read.');
    }

    $sheets = [];
    $summaryRows = [
        [
            ['value' => 'SLEFAS FINANCIAL REPORT', 'type' => 'String', 'style' => 4],
            ['value' => $report['title'], 'type' => 'String', 'style' => 4],
        ],
        [
            ['value' => 'Student', 'type' => 'String'],
            ['value' => $report['student'], 'type' => 'String'],
        ],
        [
            ['value' => 'Date range', 'type' => 'String'],
            ['value' => $report['range_label'], 'type' => 'String'],
        ],
        [
            ['value' => 'Generated', 'type' => 'String'],
            ['value' => date('Y-m-d'), 'type' => 'Date', 'style' => 2],
        ],
        [],
        reportsExcelHeader(['Metric', 'Value']),
        [
            ['value' => 'Total expenditure', 'type' => 'String'],
            ['value' => $report['summary']['total'], 'type' => 'Number', 'style' => 1],
        ],
        [
            ['value' => 'Transactions', 'type' => 'String'],
            ['value' => $report['summary']['transactions'], 'type' => 'Integer'],
        ],
        [
            ['value' => 'Average expense', 'type' => 'String'],
            ['value' => $report['summary']['average'], 'type' => 'Number', 'style' => 1],
        ],
    ];
    $sheets[] = [
        'name' => 'Summary',
        'widths' => [27, 38],
        'rows' => $summaryRows,
        'filter' => false,
    ];

    if ($report['includes_categories']) {
        $rows = [reportsExcelHeader(['Category', 'Expenditure', 'Transactions', 'Share of total'])];
        foreach ($report['categories'] as $category) {
            $rows[] = [
                ['value' => $category['category_name'], 'type' => 'String'],
                ['value' => $category['total'], 'type' => 'Number', 'style' => 1],
                ['value' => $category['transactions'], 'type' => 'Integer'],
                ['value' => $category['share'] / 100, 'type' => 'Number', 'style' => 3],
            ];
        }
        $sheets[] = [
            'name' => 'Category Breakdown',
            'widths' => [30, 18, 16, 18],
            'rows' => $rows,
            'filter' => true,
        ];
    }

    if ($report['includes_expenses']) {
        $rows = [reportsExcelHeader(['Date', 'Item', 'Category', 'Quantity', 'Unit', 'Unit price', 'Total amount', 'Description'])];
        foreach ($report['expenses'] as $expense) {
            $rows[] = [
                ['value' => $expense['expense_date'], 'type' => 'Date', 'style' => 2],
                ['value' => $expense['item_name'], 'type' => 'String'],
                ['value' => $expense['category_name'], 'type' => 'String'],
                ['value' => $expense['quantity'], 'type' => 'Number'],
                ['value' => $expense['unit_of_measure'] ?: '', 'type' => 'String'],
                ['value' => $expense['unit_price'], 'type' => 'Number', 'style' => 1],
                ['value' => $expense['total_amount'], 'type' => 'Number', 'style' => 1],
                ['value' => $expense['description'] ?: '', 'type' => 'String'],
            ];
        }
        $sheets[] = [
            'name' => 'Expense Details',
            'widths' => [15, 28, 24, 13, 13, 16, 16, 42],
            'rows' => $rows,
            'filter' => true,
        ];
    }

    if ($report['includes_monthly']) {
        $rows = [reportsExcelHeader(['Month', 'Expenditure', 'Transactions', 'Budget', 'Remaining balance', 'Budget used', 'Status'])];
        foreach ($report['months'] as $month) {
            $rows[] = [
                ['value' => $month['month_start'], 'type' => 'Date', 'style' => 2],
                ['value' => $month['total'], 'type' => 'Number', 'style' => 1],
                ['value' => $month['transactions'], 'type' => 'Integer'],
                [
                    'value' => $month['budget'] ?? '',
                    'type' => $month['budget'] === null ? 'String' : 'Number',
                    'style' => $month['budget'] === null ? null : 1,
                ],
                [
                    'value' => $month['remaining'] ?? '',
                    'type' => $month['remaining'] === null ? 'String' : 'Number',
                    'style' => $month['remaining'] === null ? null : 1,
                ],
                [
                    'value' => $month['budget'] === null ? '' : $month['percentage'] / 100,
                    'type' => $month['budget'] === null ? 'String' : 'Number',
                    'style' => $month['budget'] === null ? null : 3,
                ],
                ['value' => $month['status'], 'type' => 'String'],
            ];
        }
        $sheets[] = [
            'name' => $report['type'] === 'budget_performance' ? 'Budget Performance' : 'Monthly Financial',
            'widths' => [18, 18, 15, 18, 20, 15, 23],
            'rows' => $rows,
            'filter' => true,
        ];
    }

    $xmlSheets = '';
    $relationshipXml = '';
    $contentOverrides = '';
    foreach ($sheets as $index => $sheet) {
        $sheetNumber = $index + 1;
        $xmlSheets .= '<sheet name="' . reportsXmlEscape($sheet['name']) . '" sheetId="' . $sheetNumber . '" r:id="rId' . $sheetNumber . '"/>';
        $relationshipXml .= '<Relationship Id="rId' . $sheetNumber . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sheetNumber . '.xml"/>';
        $contentOverrides .= '<Override PartName="/xl/worksheets/sheet' . $sheetNumber . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $styleRelationshipId = count($sheets) + 1;
    $relationshipXml .= '<Relationship Id="rId' . $styleRelationshipId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
            . $contentOverrides
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $xmlSheets . '</sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $relationshipXml
            . '</Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3"><numFmt numFmtId="164" formatCode="&quot;GH₵&quot;#,##0.00"/>'
            . '<numFmt numFmtId="165" formatCode="0.0%"/><numFmt numFmtId="166" formatCode="dd mmm yyyy"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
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
        'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . reportsXmlEscape($report['title']) . '</dc:title>'
            . '<dc:creator>SLEFAS</dc:creator><dc:description>Financial report for ' . reportsXmlEscape($report['student']) . '</dc:description>'
            . '</cp:coreProperties>',
        'docProps/app.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>SLEFAS Reports</Application><TitlesOfParts><vt:vector size="' . count($sheets) . '" baseType="lpstr">'
            . implode('', array_map(function ($sheet) {
                return '<vt:lpstr>' . reportsXmlEscape($sheet['name']) . '</vt:lpstr>';
            }, $sheets))
            . '</vt:vector></TitlesOfParts></Properties>',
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

    foreach ($sheets as $index => $sheet) {
        $files['xl/worksheets/sheet' . ($index + 1) . '.xml'] = reportsExcelSheet(
            $sheet['name'],
            $sheet['widths'],
            $sheet['rows'],
            $sheet['filter'],
            $index === 0
        );
    }

    $temporaryBase = tempnam(sys_get_temp_dir(), 'slefas-report-');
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

function reportsPdfHtml($report)
{
    $logoPath = __DIR__ . '/../assets/images/logo/horizontal-for-light-backgrounds.png';
    $logoBinary = file_get_contents($logoPath);
    if ($logoBinary === false) {
        throw new RuntimeException('SLEFAS report logo could not be read.');
    }
    $logoDataUri = 'data:image/png;base64,' . base64_encode($logoBinary);

    $html = '<!doctype html><html lang="en"><head><meta charset="UTF-8"><style>'
        . '@page{margin:28px 30px 42px}body{font-family:"DejaVu Sans",sans-serif;color:#1F2024;font-size:9px;line-height:1.45}'
        . '.pdf-brand{display:block;width:150px;height:auto}'
        . 'h1{color:#1B2A4A;font-size:20px;margin:17px 0 5px}h2{color:#1B2A4A;border-bottom:1px solid #E8E2D2;font-size:12px;margin:22px 0 9px;padding-bottom:5px}'
        . '.muted{color:#686a70}.meta{border-collapse:collapse;margin:10px 0 16px;width:100%}.meta td{padding:5px 7px;border:1px solid #EAE7DE}'
        . '.metrics{border-collapse:collapse;margin:10px 0 18px;width:100%}.metrics td{background:#F9F5E9;padding:9px;border:1px solid #EAE7DE;width:33%}.metrics strong{color:#1B2A4A;display:block;font-size:12px;margin-top:3px}'
        . 'table.data{border-collapse:collapse;width:100%;margin:7px 0 15px}table.data th{background:#1B2A4A;color:#fff;text-align:left;padding:7px 6px;font-size:8px}table.data td{border-bottom:1px solid #EAE7DE;padding:6px;vertical-align:top}table.data tr:nth-child(even) td{background:#FBFAF7}'
        . '.right{text-align:right}.footer{position:fixed;bottom:-26px;left:0;right:0;border-top:1px solid #EAE7DE;padding-top:6px;color:#777;font-size:8px}'
        . '</style></head><body>';
    $html .= '<div><img class="pdf-brand" src="' . reportsEscape($logoDataUri) . '" alt="SLEFAS"></div>'
        . '<h1>' . reportsEscape($report['title']) . '</h1>'
        . '<p class="muted">Student financial report · ' . reportsEscape($report['range_label']) . '</p>'
        . '<table class="meta"><tr><td><strong>Student</strong><br>' . reportsEscape($report['student']) . '</td>'
        . '<td><strong>Report period</strong><br>' . reportsEscape($report['range_label']) . '</td>'
        . '<td><strong>Generated</strong><br>' . reportsEscape(date('F j, Y')) . '</td></tr></table>';

    $html .= '<table class="metrics"><tr><td>Total expenditure<strong>' . reportsMoney($report['summary']['total']) . '</strong></td>'
        . '<td>Transactions<strong>' . number_format($report['summary']['transactions']) . '</strong></td>'
        . '<td>Average expense<strong>' . reportsMoney($report['summary']['average']) . '</strong></td></tr></table>';

    if ($report['includes_categories']) {
        $html .= '<h2>Category breakdown</h2><table class="data"><thead><tr><th>Category</th><th class="right">Expenditure</th><th class="right">Transactions</th><th class="right">Share</th></tr></thead><tbody>';
        foreach ($report['categories'] as $category) {
            $html .= '<tr><td>' . reportsEscape($category['category_name']) . '</td><td class="right">'
                . reportsMoney($category['total']) . '</td><td class="right">' . number_format($category['transactions'])
                . '</td><td class="right">' . number_format($category['share'], 1) . '%</td></tr>';
        }
        $html .= '</tbody></table>';
    }

    if ($report['includes_expenses']) {
        $html .= '<h2>Detailed expenses</h2><table class="data"><thead><tr><th>Date</th><th>Item</th><th>Category</th><th class="right">Quantity</th><th class="right">Unit price</th><th class="right">Total</th></tr></thead><tbody>';
        foreach ($report['expenses'] as $expense) {
            $quantity = rtrim(rtrim(number_format((float) $expense['quantity'], 2, '.', ''), '0'), '.');
            $html .= '<tr><td>' . reportsEscape(reportsDateLabel($expense['expense_date'])) . '</td><td>'
                . reportsEscape($expense['item_name']) . '</td><td>' . reportsEscape($expense['category_name'])
                . '</td><td class="right">' . reportsEscape($quantity) . '</td><td class="right">'
                . reportsMoney($expense['unit_price']) . '</td><td class="right">' . reportsMoney($expense['total_amount'])
                . '</td></tr>';
        }
        $html .= '</tbody></table>';
    }

    if ($report['includes_monthly']) {
        $heading = $report['type'] === 'budget_performance' ? 'Budget performance' : 'Monthly financial report';
        $html .= '<h2>' . reportsEscape($heading) . '</h2><table class="data"><thead><tr><th>Month</th><th class="right">Expenditure</th><th class="right">Transactions</th><th class="right">Budget</th><th class="right">Remaining</th><th class="right">Used</th><th>Status</th></tr></thead><tbody>';
        foreach ($report['months'] as $month) {
            $html .= '<tr><td>' . reportsEscape($month['month_label']) . '</td><td class="right">'
                . reportsMoney($month['total']) . '</td><td class="right">' . number_format($month['transactions'])
                . '</td><td class="right">' . ($month['budget'] === null ? '—' : reportsMoney($month['budget']))
                . '</td><td class="right">' . ($month['remaining'] === null ? '—' : reportsMoney($month['remaining']))
                . '</td><td class="right">' . ($month['budget'] === null ? '—' : number_format($month['percentage'], 1) . '%')
                . '</td><td>' . reportsEscape($month['status']) . '</td></tr>';
        }
        $html .= '</tbody></table>';
    }

    $html .= '<div class="footer">SLEFAS · Student Living Expenses &amp; Financial Analysis System</div></body></html>';

    return $html;
}

$reportTypes = [
    'expense_summary' => 'Expense Summary',
    'detailed_expenses' => 'Detailed Expense Report',
    'category_spending' => 'Category Spending Report',
    'monthly_financial' => 'Monthly Financial Report',
    'budget_performance' => 'Budget Performance Report',
];
$periodNames = [
    'month' => 'This Month',
    'last_month' => 'Last Month',
    'last_3_months' => 'Last 3 Months',
    'year' => 'This Year',
    'custom' => 'Custom Date Range',
];
$today = new DateTimeImmutable('today');
$todayString = $today->format('Y-m-d');
$reportType = isset($_GET['report_type']) && is_string($_GET['report_type'])
    ? $_GET['report_type']
    : 'expense_summary';
$period = isset($_GET['period']) && is_string($_GET['period'])
    ? $_GET['period']
    : 'month';
$customFrom = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : '';
$customTo = isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : '';
$downloadFormat = isset($_GET['format']) && is_string($_GET['format'])
    ? $_GET['format']
    : '';
$errors = [];

if (!isset($reportTypes[$reportType])) {
    $reportType = 'expense_summary';
    $errors[] = 'Choose a valid report type.';
}
if (!isset($periodNames[$period])) {
    $period = 'month';
    $errors[] = 'Choose a valid date range.';
}
if ($downloadFormat !== '' && !in_array($downloadFormat, ['pdf', 'excel'], true)) {
    $errors[] = 'Choose a valid download format.';
}

if ($period === 'custom') {
    if (
        !reportsValidDate($customFrom)
        || !reportsValidDate($customTo)
        || $customFrom > $customTo
        || $customTo > $todayString
    ) {
        $errors[] = 'Enter valid custom dates, with the end date today or earlier.';
        $period = 'month';
        $customFrom = '';
        $customTo = '';
    } else {
        $rangeStart = new DateTimeImmutable($customFrom);
        $rangeEnd = new DateTimeImmutable($customTo);
    }
}

if ($period !== 'custom') {
    switch ($period) {
        case 'last_month':
            $rangeStart = $today->modify('first day of last month');
            $rangeEnd = $today->modify('last day of last month');
            break;
        case 'last_3_months':
            $rangeStart = $today->modify('first day of this month')->modify('-2 months');
            $rangeEnd = $today;
            break;
        case 'year':
            $rangeStart = $today->setDate((int) $today->format('Y'), 1, 1);
            $rangeEnd = $today;
            break;
        case 'month':
        default:
            $rangeStart = $today->modify('first day of this month');
            $rangeEnd = $today;
            break;
    }
}

$startDate = $rangeStart->format('Y-m-d');
$endDate = $rangeEnd->format('Y-m-d');
$rangeLabel = $rangeStart->format('M j, Y') === $rangeEnd->format('M j, Y')
    ? $rangeStart->format('F j, Y')
    : $rangeStart->format('M j, Y') . ' – ' . $rangeEnd->format('M j, Y');
$reportTitle = $reportTypes[$reportType];
$summary = ['total' => 0.0, 'transactions' => 0, 'average' => 0.0];
$categories = [];
$expenses = [];
$months = [];
$reportError = false;
$unreadNotifications = 0;
$includesCategories = in_array($reportType, ['expense_summary', 'category_spending', 'monthly_financial'], true);
$includesExpenses = $reportType === 'detailed_expenses';
$includesMonthly = in_array($reportType, ['monthly_financial', 'budget_performance'], true);

if (!$errors) {
    try {
        $summaryQuery = $pdo->prepare(
            'SELECT COALESCE(SUM(e.total_amount), 0) AS total,
                    COUNT(*) AS transactions
             FROM expenses e
             WHERE e.user_id = :user_id
               AND e.expense_date >= :start_date
               AND e.expense_date <= :end_date'
        );
        $summaryQuery->execute([
            'user_id' => $userId,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
        $summaryRow = $summaryQuery->fetch(PDO::FETCH_ASSOC);
        if ($summaryRow) {
            $summary['total'] = (float) $summaryRow['total'];
            $summary['transactions'] = (int) $summaryRow['transactions'];
            $summary['average'] = $summary['transactions'] > 0
                ? $summary['total'] / $summary['transactions']
                : 0.0;
        }

        if ($includesCategories) {
            $categoryQuery = $pdo->prepare(
                'SELECT c.category_id, c.category_name,
                        COALESCE(SUM(e.total_amount), 0) AS category_total,
                        COUNT(e.expense_id) AS transactions
                 FROM categories c
                 LEFT JOIN expenses e
                   ON e.category_id = c.category_id
                  AND e.user_id = :user_id
                  AND e.expense_date >= :start_date
                  AND e.expense_date <= :end_date
                 GROUP BY c.category_id, c.category_name
                 ORDER BY category_total DESC, c.category_name ASC'
            );
            $categoryQuery->execute([
                'user_id' => $userId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);
            foreach ($categoryQuery->fetchAll(PDO::FETCH_ASSOC) as $categoryRow) {
                $categoryTotal = (float) $categoryRow['category_total'];
                $categories[] = [
                    'category_name' => $categoryRow['category_name'],
                    'total' => $categoryTotal,
                    'transactions' => (int) $categoryRow['transactions'],
                    'share' => $summary['total'] > 0
                        ? ($categoryTotal / $summary['total']) * 100
                        : 0.0,
                ];
            }
        }

        if ($includesExpenses) {
            $expenseQuery = $pdo->prepare(
                'SELECT e.expense_id, e.item_name, e.quantity, e.unit_of_measure,
                        e.unit_price, e.total_amount, e.expense_date, e.description,
                        c.category_name
                 FROM expenses e
                 INNER JOIN categories c ON c.category_id = e.category_id
                 WHERE e.user_id = :user_id
                   AND e.expense_date >= :start_date
                   AND e.expense_date <= :end_date
                 ORDER BY e.expense_date DESC, e.expense_id DESC'
            );
            $expenseQuery->execute([
                'user_id' => $userId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);
            $expenses = $expenseQuery->fetchAll(PDO::FETCH_ASSOC);
        }

        if ($includesMonthly) {
            $monthlyQuery = $pdo->prepare(
                "SELECT DATE_FORMAT(e.expense_date, '%Y-%m-01') AS month_start,
                        COALESCE(SUM(e.total_amount), 0) AS total,
                        COUNT(*) AS transactions
                 FROM expenses e
                 WHERE e.user_id = :user_id
                   AND e.expense_date >= :start_date
                   AND e.expense_date <= :end_date
                 GROUP BY month_start
                 ORDER BY month_start"
            );
            $monthlyQuery->execute([
                'user_id' => $userId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);
            $monthlyTotals = [];
            foreach ($monthlyQuery->fetchAll(PDO::FETCH_ASSOC) as $monthlyRow) {
                $monthlyTotals[$monthlyRow['month_start']] = [
                    'total' => (float) $monthlyRow['total'],
                    'transactions' => (int) $monthlyRow['transactions'],
                ];
            }

            $firstMonth = $rangeStart->modify('first day of this month');
            $lastMonth = $rangeEnd->modify('first day of this month');
            $budgetQuery = $pdo->prepare(
                'SELECT budget_month, budget_amount, budget_id
                 FROM budgets
                 WHERE user_id = :user_id
                   AND budget_month >= :first_month
                   AND budget_month <= :last_month
                 ORDER BY budget_month ASC, budget_id DESC'
            );
            $budgetQuery->execute([
                'user_id' => $userId,
                'first_month' => $firstMonth->format('Y-m-d'),
                'last_month' => $lastMonth->format('Y-m-d'),
            ]);
            $budgetAmounts = [];
            foreach ($budgetQuery->fetchAll(PDO::FETCH_ASSOC) as $budgetRow) {
                $key = $budgetRow['budget_month'];
                if (!isset($budgetAmounts[$key])) {
                    $budgetAmounts[$key] = (float) $budgetRow['budget_amount'];
                }
            }

            for ($month = $firstMonth; $month <= $lastMonth; $month = $month->modify('+1 month')) {
                $key = $month->format('Y-m-01');
                $monthTotals = $monthlyTotals[$key] ?? ['total' => 0.0, 'transactions' => 0];
                $monthBudget = $budgetAmounts[$key] ?? null;
                $percentage = $monthBudget !== null && $monthBudget > 0
                    ? ($monthTotals['total'] / $monthBudget) * 100
                    : 0.0;
                if ($monthBudget === null) {
                    $status = 'No budget set';
                    $remaining = null;
                } elseif ($percentage >= 100) {
                    $status = 'Budget exceeded';
                    $remaining = $monthBudget - $monthTotals['total'];
                } elseif ($percentage >= 80) {
                    $status = 'Approaching budget';
                    $remaining = $monthBudget - $monthTotals['total'];
                } else {
                    $status = 'On track';
                    $remaining = $monthBudget - $monthTotals['total'];
                }
                $months[] = [
                    'month_start' => $key,
                    'month_label' => $month->format('F Y'),
                    'total' => $monthTotals['total'],
                    'transactions' => $monthTotals['transactions'],
                    'budget' => $monthBudget,
                    'remaining' => $remaining,
                    'percentage' => $percentage,
                    'status' => $status,
                ];
            }
        }

        $notificationQuery = $pdo->prepare(
            "SELECT COUNT(*)
             FROM notifications
             WHERE user_id = :user_id
               AND status = 'unread'"
        );
        $notificationQuery->execute(['user_id' => $userId]);
        $unreadNotifications = (int) $notificationQuery->fetchColumn();
    } catch (PDOException $exception) {
        error_log('SLEFAS report data query failed: ' . $exception->getMessage());
        $reportError = true;
        $errors[] = 'Report data could not be loaded. Please try again later.';
    }
}

$report = [
    'type' => $reportType,
    'title' => $reportTitle,
    'student' => $fullName,
    'range_label' => $rangeLabel,
    'start_date' => $startDate,
    'end_date' => $endDate,
    'summary' => $summary,
    'categories' => $categories,
    'expenses' => $expenses,
    'months' => $months,
    'includes_categories' => $includesCategories,
    'includes_expenses' => $includesExpenses,
    'includes_monthly' => $includesMonthly,
];

if ($downloadFormat !== '' && !$errors && !$reportError) {
    $fileSlug = preg_replace('/[^a-z0-9]+/', '-', strtolower($reportType));
    $fileBase = 'slefas-' . trim($fileSlug, '-') . '-' . date('Ymd');

    if ($downloadFormat === 'pdf') {
        $autoloadPath = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoloadPath)) {
            http_response_code(500);
            exit('PDF export is unavailable. Install the project Composer dependencies first.');
        }

        require_once $autoloadPath;
        $options = new \Dompdf\Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml(reportsPdfHtml($report), 'UTF-8');
        $dompdf->setPaper('A4', $includesExpenses ? 'landscape' : 'portrait');
        $dompdf->render();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fileBase . '.pdf"');
        header('Cache-Control: private, no-store, max-age=0');
        echo $dompdf->output();
        exit;
    }

    try {
        $workbook = reportsExcelWorkbook($report);
    } catch (PharException | RuntimeException $exception) {
        error_log('SLEFAS Excel report export failed: ' . $exception->getMessage());
        http_response_code(500);
        exit('Excel export failed. Please try again later.');
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.xlsx"');
    header('Content-Length: ' . strlen($workbook));
    header('Cache-Control: private, no-store, max-age=0');
    echo $workbook;
    exit;
}

$nameParts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);
$avatarInitials = '';
if ($nameParts) {
    $avatarInitials = mb_strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'), 'UTF-8');
    if (count($nameParts) > 1) {
        $avatarInitials .= mb_strtoupper(mb_substr($nameParts[count($nameParts) - 1], 0, 1, 'UTF-8'), 'UTF-8');
    }
}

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
    <title>Reports | SLEFAS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/reports.css">
    <link rel="stylesheet" href="../assets/css/buttons.css">
    <link rel="stylesheet" href="../assets/css/logo.css">
    <script src="../assets/js/logo-switcher.js" defer></script>
    <script src="../assets/js/reports.js" defer></script>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar" id="sidebar" aria-label="Main navigation">
            <a class="brand" href="dashboard.php" aria-label="SLEFAS dashboard">
                <img class="slefas-logo brand-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS">
            </a>
            <p class="nav-caption">WORKSPACE</p>
            <nav class="main-nav">
                <a class="nav-link" href="dashboard.php"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg><span>Dashboard</span></a>
                <a class="nav-link" href="expenses.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16M4 12h16M4 18.5h16"/><circle cx="7" cy="5.5" r="1"/><circle cx="7" cy="12" r="1"/><circle cx="7" cy="18.5" r="1"/></svg><span>My Expenses</span></a>
                <a class="nav-link" href="add-expense.php"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 8v8M8 12h8"/></svg><span>Add Expense</span></a>
                <a class="nav-link" href="budget.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16V9.5M12 16V5.5M17.5 16v-4"/><path d="m5 7 6-3 5 4 3-2"/></svg><span>Budget Management</span></a>
                <a class="nav-link" href="analytics.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5M4 19.5h16"/><path d="m7 15 4-4 3 2 5-6"/></svg><span>Financial Analytics</span></a>
                <a class="nav-link active" href="reports.php" aria-current="page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg><span>Reports</span></a>
            </nav>
            <p class="nav-caption nav-caption-secondary">ACCOUNT</p>
            <nav class="main-nav">
                <a class="nav-link" href="notifications.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span>Notifications</span><?php if ($unreadNotifications > 0): ?><span class="nav-count"><?= $unreadNotifications ?></span><?php endif; ?></a>
                <a class="nav-link" href="profile.php"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5"/></svg><span>My Profile</span></a>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-user"><span class="avatar avatar-small"><?= reportsEscape($avatarInitials ?: 'S') ?></span><span class="sidebar-user-copy"><strong><?= reportsEscape($fullName) ?></strong><small>Student account</small></span></div>
                <a class="nav-link logout-link" href="../logout.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10"/><path d="M14 8l4 4-4 4M18 12H9"/></svg><span>Logout</span></a>
            </div>
        </aside>
        <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
        <main class="main-content">
            <header class="topbar">
                <button class="icon-button menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5h16M4 12h16M4 17.5h16"/></svg></button>
                <div class="topbar-date"><?= date('l, d F Y') ?></div>
                <div class="topbar-actions">
                    <button class="icon-button theme-toggle" id="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme" aria-pressed="false"><svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg><svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.2 15.2A8.5 8.5 0 0 1 8.8 3.8 8.5 8.5 0 1 0 20.2 15.2Z"/></svg></button>
                    <a class="icon-button notification-button" href="notifications.php" aria-label="View notifications"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><?php if ($unreadNotifications > 0): ?><span class="notification-dot" aria-hidden="true"></span><?php endif; ?></a>
                    <div class="header-user"><span class="avatar"><?= reportsEscape($avatarInitials ?: 'S') ?></span><span class="header-user-name"><?= reportsEscape($fullName) ?></span></div>
                </div>
            </header>

            <div class="dashboard-content reports-content">
                <section class="page-heading">
                    <div><p class="eyebrow">YOUR FINANCIAL RECORDS</p><h1>Reports</h1><p class="page-subtitle">Create a clear, downloadable report from your recorded expenses.</p></div>
                    <a class="primary-button reports-add-link" href="add-expense.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>Add Expense</span></a>
                </section>

                <?php if ($errors): ?>
                    <div class="reports-message" role="alert">
                        <?php foreach (array_unique($errors) as $error): ?><p><?= reportsEscape($error) ?></p><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <section class="panel report-generator-panel" aria-labelledby="generator-title">
                    <div class="section-heading">
                        <div><p class="eyebrow">BUILD YOUR REPORT</p><h2 id="generator-title">Report generation</h2><p class="report-panel-intro">Choose the information and period you want to review.</p></div>
                        <span class="report-panel-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg></span>
                    </div>
                    <form id="report-generator" class="report-generator" action="reports.php" method="get">
                        <div class="report-field">
                            <label for="report-type">Report type</label>
                            <select id="report-type" name="report_type">
                                <?php foreach ($reportTypes as $typeValue => $typeLabel): ?>
                                    <option value="<?= reportsEscape($typeValue) ?>" <?= $reportType === $typeValue ? 'selected' : '' ?>><?= reportsEscape($typeLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="report-field">
                            <label for="report-period">Date range</label>
                            <select id="report-period" name="period">
                                <?php foreach ($periodNames as $periodValue => $periodLabel): ?>
                                    <option value="<?= reportsEscape($periodValue) ?>" <?= $period === $periodValue ? 'selected' : '' ?>><?= reportsEscape($periodLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <label class="report-field custom-date-field" for="custom-from" <?= $period === 'custom' ? '' : 'hidden' ?>>
                            <span>Start date</span>
                            <input id="custom-from" type="date" name="from" value="<?= reportsEscape($customFrom) ?>" max="<?= reportsEscape($todayString) ?>">
                        </label>
                        <label class="report-field custom-date-field" for="custom-to" <?= $period === 'custom' ? '' : 'hidden' ?>>
                            <span>End date</span>
                            <input id="custom-to" type="date" name="to" value="<?= reportsEscape($customTo) ?>" max="<?= reportsEscape($todayString) ?>">
                        </label>
                        <div class="report-actions">
                            <button class="secondary-button preview-button" type="submit">Generate Preview</button>
                        </div>
                    </form>
                    <p class="report-range-note">Custom reports may cover any valid dates up to today. Amounts come from your own saved records.</p>
                </section>

                <?php if (!$errors && !$reportError): ?>
                    <section class="panel report-preview-panel" aria-labelledby="preview-title">
                        <div class="section-heading report-preview-heading">
                            <div><p class="eyebrow">READY TO REVIEW</p><h2 id="preview-title">Report preview</h2></div>
                            <div class="export-actions">
                                <button class="secondary-button export-button export-pdf" type="submit" form="report-generator" formmethod="get" formaction="reports.php?format=pdf">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h4"/></svg><span>Download PDF</span>
                                </button>
                                <button class="primary-button export-button" type="submit" form="report-generator" formmethod="get" formaction="reports.php?format=excel">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M4 20h16"/></svg><span>Download Excel</span>
                                </button>
                            </div>
                        </div>
                        <div class="report-document">
                            <header class="report-document-header">
                                <div class="report-document-brand"><img class="slefas-logo" src="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-light="../assets/images/logo/horizontal-for-light-backgrounds.png" data-logo-dark="../assets/images/logo/horizontal-for-dark-backgrounds.png" width="2000" height="568" alt="SLEFAS"></div>
                                <div class="report-document-heading"><h3><?= reportsEscape($reportTitle) ?></h3><p><?= reportsEscape($rangeLabel) ?></p></div>
                                <div class="report-document-student"><span>Prepared for</span><strong><?= reportsEscape($fullName) ?></strong></div>
                            </header>
                            <div class="report-metrics">
                                <article><span>Total expenditure</span><strong><?= reportsMoney($summary['total']) ?></strong></article>
                                <article><span>Transactions</span><strong><?= number_format($summary['transactions']) ?></strong></article>
                                <article><span>Average expense</span><strong><?= reportsMoney($summary['average']) ?></strong></article>
                            </div>

                            <?php if ($includesCategories): ?>
                                <section class="report-preview-section">
                                    <div class="report-section-heading"><div><p class="eyebrow">SPENDING MIX</p><h4>Category breakdown</h4></div></div>
                                    <?php if ($categories): ?>
                                        <div class="report-table-scroll">
                                            <table class="report-table">
                                                <thead><tr><th scope="col">Category</th><th scope="col">Transactions</th><th scope="col">Expenditure</th><th scope="col">Share</th></tr></thead>
                                                <tbody>
                                                    <?php foreach ($categories as $category): ?>
                                                        <tr><td><?= reportsEscape($category['category_name']) ?></td><td><?= number_format($category['transactions']) ?></td><td class="report-amount"><?= reportsMoney($category['total']) ?></td><td><?= number_format($category['share'], 1) ?>%</td></tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else: ?>
                                        <p class="report-empty-note">No categories are available.</p>
                                    <?php endif; ?>
                                </section>
                            <?php endif; ?>

                            <?php if ($includesExpenses): ?>
                                <section class="report-preview-section">
                                    <div class="report-section-heading"><div><p class="eyebrow">TRANSACTION RECORD</p><h4>Detailed expenses</h4></div><span class="report-count"><?= number_format(count($expenses)) ?> rows</span></div>
                                    <?php if ($expenses): ?>
                                        <div class="report-table-scroll">
                                            <table class="report-table">
                                                <thead><tr><th scope="col">Date</th><th scope="col">Item</th><th scope="col">Category</th><th scope="col">Quantity</th><th scope="col">Unit price</th><th scope="col">Total</th></tr></thead>
                                                <tbody>
                                                    <?php foreach (array_slice($expenses, 0, 20) as $expense): ?>
                                                        <?php $quantity = rtrim(rtrim(number_format((float) $expense['quantity'], 2, '.', ''), '0'), '.'); ?>
                                                        <tr><td><?= reportsEscape(reportsDateLabel($expense['expense_date'])) ?></td><td><?= reportsEscape($expense['item_name']) ?></td><td><?= reportsEscape($expense['category_name']) ?></td><td><?= reportsEscape($quantity) ?><?= $expense['unit_of_measure'] ? ' ' . reportsEscape($expense['unit_of_measure']) : '' ?></td><td class="report-amount"><?= reportsMoney($expense['unit_price']) ?></td><td class="report-amount"><?= reportsMoney($expense['total_amount']) ?></td></tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <?php if (count($expenses) > 20): ?><p class="report-range-note">Preview shows 20 of <?= number_format(count($expenses)) ?> rows. The downloads contain the complete report.</p><?php endif; ?>
                                    <?php else: ?>
                                        <p class="report-empty-note">No expense transactions fall within this date range.</p>
                                    <?php endif; ?>
                                </section>
                            <?php endif; ?>

                            <?php if ($includesMonthly): ?>
                                <section class="report-preview-section">
                                    <div class="report-section-heading"><div><p class="eyebrow">MONTHLY OVERVIEW</p><h4><?= $reportType === 'budget_performance' ? 'Budget performance' : 'Monthly financial summary' ?></h4></div></div>
                                    <div class="report-table-scroll">
                                        <table class="report-table">
                                            <thead><tr><th scope="col">Month</th><th scope="col">Expenditure</th><th scope="col">Transactions</th><th scope="col">Budget</th><th scope="col">Remaining</th><th scope="col">Used</th><th scope="col">Status</th></tr></thead>
                                            <tbody>
                                                <?php foreach ($months as $month): ?>
                                                    <tr><td><?= reportsEscape($month['month_label']) ?></td><td class="report-amount"><?= reportsMoney($month['total']) ?></td><td><?= number_format($month['transactions']) ?></td><td><?= $month['budget'] === null ? '—' : reportsMoney($month['budget']) ?></td><td class="<?= $month['remaining'] !== null && $month['remaining'] < 0 ? 'report-negative' : '' ?>"><?= $month['remaining'] === null ? '—' : reportsMoney($month['remaining']) ?></td><td><?= $month['budget'] === null ? '—' : number_format($month['percentage'], 1) . '%' ?></td><td><span class="report-status <?= $month['status'] === 'Budget exceeded' ? 'is-exceeded' : ($month['status'] === 'Approaching budget' ? 'is-approaching' : '') ?>"><?= reportsEscape($month['status']) ?></span></td></tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            <?php endif; ?>
                            <footer class="report-document-footer"><span>Generated <?= reportsEscape(date('F j, Y')) ?></span><span>GH₵ amounts · SLEFAS student report</span></footer>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="panel recent-reports-panel" aria-labelledby="recent-reports-title">
                    <div class="section-heading"><div><p class="eyebrow">YOUR DOWNLOADS</p><h2 id="recent-reports-title">Recent reports</h2></div></div>
                    <div class="report-history-empty">
                        <span class="report-history-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v5h5M9 13h6M9 16.5h6"/></svg></span>
                        <div><strong>Report history is not stored yet</strong><p>Downloads are generated on demand. No report history table exists, so previous downloads are not listed or recorded.</p></div>
                    </div>
                </section>

                <footer class="page-footer"><span>© <?= date('Y') ?> SLEFAS</span><span>Reports use your saved expense and budget records.</span></footer>
            </div>
        </main>
    </div>
</body>
</html>
