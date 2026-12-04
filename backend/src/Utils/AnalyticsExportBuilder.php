<?php

declare(strict_types=1);

namespace App\Utils;

use ZipArchive;

/**
 * Generates tenant-scoped CSV, OOXML (.xlsx), and PDF 1.4 analytics reports
 * without external third-party reporting dependencies.
 */
final class AnalyticsExportBuilder
{
    /**
     * @param array<string, mixed> $report
     */
    public static function build(string $format, array $report): array
    {
        $fmt = strtolower(trim($format));
        $slug = preg_replace('/[^a-z0-9_-]+/i', '-', (string) ($report['business_name'] ?? 'bbg-tenant'));
        $slug = trim((string) $slug, '-') ?: 'bbg-tenant';
        $dateStamp = gmdate('Ymd_His');

        return match ($fmt) {
            'csv' => [
                'filename' => "{$slug}-analytics-{$dateStamp}.csv",
                'mime_type' => 'text/csv; charset=utf-8',
                'content_base64' => base64_encode(self::buildCsv($report)),
            ],
            'xlsx', 'excel' => [
                'filename' => "{$slug}-analytics-{$dateStamp}.xlsx",
                'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'content_base64' => base64_encode(self::buildXlsx($report)),
            ],
            'pdf' => [
                'filename' => "{$slug}-analytics-{$dateStamp}.pdf",
                'mime_type' => 'application/pdf',
                'content_base64' => base64_encode(self::buildPdf($report)),
            ],
            default => throw new \InvalidArgumentException('Unsupported export format. Allowed: pdf, xlsx, csv.'),
        };
    }

    private static function buildCsv(array $report): string
    {
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            throw new \RuntimeException('Unable to allocate memory stream for CSV export.');
        }
        // UTF-8 BOM for Excel compatibility
        fwrite($fh, "\xEF\xBB\xBF");

        fputcsv($fh, ['BBG Workspace Analytics Report']);
        fputcsv($fh, ['Business', (string) ($report['business_name'] ?? '')]);
        fputcsv($fh, ['Reporting Period', self::periodLabel($report)]);
        fputcsv($fh, ['Timezone', (string) ($report['timezone'] ?? 'Asia/Kolkata')]);
        fputcsv($fh, ['Generated At', (string) ($report['generated_at'] ?? '')]);
        fputcsv($fh, []);

        foreach (self::collectSheets($report) as $sheetTitle => $rows) {
            fputcsv($fh, [$sheetTitle]);
            foreach ($rows as $row) {
                fputcsv($fh, $row);
            }
            fputcsv($fh, []);
        }

        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);
        return $csv;
    }

    private static function buildXlsx(array $report): string
    {
        $sheets = self::collectSheets($report);
        $tmpFile = tempnam(sys_get_temp_dir(), 'bbg_xlsx_');
        if ($tmpFile === false) {
            throw new \RuntimeException('Unable to create temporary file for Excel export.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tmpFile);
            throw new \RuntimeException('Unable to initialize OOXML archive.');
        }

        $sheetNames = array_keys($sheets);
        $contentTypes = [
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>',
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">',
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>',
            '<Default Extension="xml" ContentType="application/xml"/>',
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>',
        ];
        $workbookSheets = [];
        $workbookRels = [];

        $idx = 1;
        foreach ($sheets as $name => $rows) {
            $safeName = self::xml(mb_substr(preg_replace('/[\\\\\\/?*\\[\\]:]/', ' ', $name) ?: 'Sheet', 0, 31));
            $contentTypes[] = "<Override PartName=\"/xl/worksheets/sheet{$idx}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $workbookSheets[] = "<sheet name=\"{$safeName}\" sheetId=\"{$idx}\" r:id=\"rId{$idx}\"/>";
            $workbookRels[] = "<Relationship Id=\"rId{$idx}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$idx}.xml\"/>";
            $zip->addFromString("xl/worksheets/sheet{$idx}.xml", self::buildSheetXml($rows));
            $idx++;
        }
        $contentTypes[] = '</Types>';

        $zip->addFromString('[Content_Types].xml', implode('', $contentTypes));
        $zip->addFromString(
            '_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        );
        $zip->addFromString(
            'xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . implode('', $workbookSheets) . '</sheets></workbook>',
        );
        $zip->addFromString(
            'xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . implode('', $workbookRels)
            . '</Relationships>',
        );
        $zip->close();

        $binary = file_get_contents($tmpFile) ?: '';
        @unlink($tmpFile);
        return $binary;
    }

    private static function buildSheetXml(array $rows): string
    {
        $xml = ['<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'];
        $rIdx = 1;
        foreach ($rows as $row) {
            $xml[] = "<row r=\"{$rIdx}\">";
            $cIdx = 0;
            foreach ($row as $cell) {
                $col = self::colLetter($cIdx) . $rIdx;
                if (is_int($cell) || is_float($cell)) {
                    $xml[] = "<c r=\"{$col}\"><v>{$cell}</v></c>";
                } else {
                    $escaped = self::xml((string) $cell);
                    $xml[] = "<c r=\"{$col}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
                }
                $cIdx++;
            }
            $xml[] = '</row>';
            $rIdx++;
        }
        $xml[] = '</sheetData></worksheet>';
        return implode('', $xml);
    }

    private static function buildPdf(array $report): string
    {
        $lines = [
            'BBG — WORKSPACE ANALYTICS REPORT',
            'Business: ' . (string) ($report['business_name'] ?? ''),
            'Reporting Period: ' . self::periodLabel($report) . ' (' . (string) ($report['timezone'] ?? 'Asia/Kolkata') . ')',
            'Generated At: ' . (string) ($report['generated_at'] ?? ''),
            str_repeat('-', 78),
        ];

        foreach (self::collectSheets($report) as $title => $rows) {
            $lines[] = '';
            $lines[] = strtoupper($title);
            foreach ($rows as $row) {
                $formatted = implode(' | ', array_map(static fn ($v): string => (string) $v, $row));
                foreach (str_split($formatted, 90) as $chunk) {
                    $lines[] = $chunk;
                }
            }
        }

        // Paginate into A4 portrait pages (50 lines per page)
        $pages = array_chunk($lines, 48);
        if ($pages === []) {
            $pages = [['BBG Workspace Analytics Report']];
        }

        $objects = [];
        $pageObjectIds = [];
        $nextId = 4; // 1: Catalog, 2: Pages, 3: Font

        foreach ($pages as $pageIndex => $pageLines) {
            $streamLines = ["BT", "/F1 10 Tf", "40 800 Td", "14 TL"];
            foreach ($pageLines as $lineIdx => $text) {
                $escaped = self::pdfEscape($text);
                if ($lineIdx === 0) {
                    $streamLines[] = "({$escaped}) Tj";
                } else {
                    $streamLines[] = "T* ({$escaped}) Tj";
                }
            }
            $footer = 'Page ' . ($pageIndex + 1) . ' of ' . count($pages);
            $streamLines[] = "ET";
            $streamLines[] = "BT /F1 8 Tf 40 28 Td (" . self::pdfEscape($footer) . ") Tj ET";
            $stream = implode("\n", $streamLines);

            $contentId = $nextId++;
            $pageId = $nextId++;
            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >>";
            $pageObjectIds[] = "{$pageId} 0 R";
        }

        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageObjectIds) . "] /Count " . count($pageObjectIds) . " >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    /**
     * Collects only the sections authorized and present in $report.
     *
     * @return array<string, list<list<string|int|float>>>
     */
    private static function collectSheets(array $report): array
    {
        $sheets = [];
        $summaryRows = [['Section', 'Metric', 'Value']];
        $currency = (string) ($report['currency'] ?? 'INR');

        if (!empty($report['sales'])) {
            $s = $report['sales']['summary'] ?? [];
            $summaryRows[] = ['Sales', "Total Sales ({$currency})", (float) ($s['total_sales'] ?? 0)];
            $summaryRows[] = ['Sales', 'Total Orders (excl. Draft/Cancelled)', (int) ($s['total_orders'] ?? 0)];
            $summaryRows[] = ['Sales', "Average Order Value ({$currency})", (float) ($s['avg_order_value'] ?? 0)];

            $salesRows = [['Date', "Sales Amount ({$currency})", 'Orders Count']];
            foreach ($report['sales']['daily_trend'] ?? [] as $row) {
                $salesRows[] = [(string) $row['date'], (float) $row['sales_amount'], (int) $row['orders_count']];
            }
            $sheets['Sales Trend'] = $salesRows;
        }

        if (!empty($report['financial'])) {
            $f = $report['financial']['summary'] ?? [];
            $summaryRows[] = ['Financial', "Payments Received ({$currency})", (float) ($f['payments_received'] ?? 0)];
            $summaryRows[] = ['Financial', "Pending Payments ({$currency})", (float) ($f['pending_payments'] ?? 0)];
            $summaryRows[] = ['Financial', "Refunds ({$currency})", (float) ($f['refunds_total'] ?? 0)];
            if (($f['total_expenses'] ?? null) !== null) {
                $summaryRows[] = ['Financial', "Expenses ({$currency})", (float) $f['total_expenses']];
            }

            $finRows = [['Payment Method', "Amount ({$currency})", 'Count']];
            foreach ($report['financial']['by_method'] ?? [] as $row) {
                $finRows[] = [(string) $row['method'], (float) $row['amount'], (int) $row['count']];
            }
            $sheets['Financial'] = $finRows;
        }

        if (!empty($report['customers'])) {
            $c = $report['customers']['summary'] ?? [];
            $summaryRows[] = ['Customers', 'Total Customers', (int) ($c['total_customers'] ?? 0)];
            $summaryRows[] = ['Customers', 'New Customers (in period)', (int) ($c['new_customers'] ?? 0)];
            $summaryRows[] = ['Customers', 'Returning Customers', (int) ($c['returning_customers'] ?? 0)];

            $custRows = [['Customer Code', 'Display Name', 'Type', 'Orders', "Total Spent ({$currency})"]];
            foreach ($report['customers']['top_customers'] ?? [] as $row) {
                $custRows[] = [
                    (string) $row['customer_code'],
                    (string) $row['display_name'],
                    (string) $row['customer_type'],
                    (int) $row['orders_count'],
                    (float) $row['total_spent'],
                ];
            }
            $sheets['Customers'] = $custRows;
        }

        if (!empty($report['products'])) {
            $p = $report['products']['summary'] ?? [];
            $summaryRows[] = ['Products', 'Total Products', (int) ($p['total_products'] ?? 0)];
            $summaryRows[] = ['Products', 'Published Products', (int) ($p['published_products'] ?? 0)];

            $prodRows = [['Product Code', 'Product Name', 'Publication', 'Status', 'Views']];
            foreach ($report['products']['product_performance'] ?? [] as $row) {
                $prodRows[] = [
                    (string) $row['product_code'],
                    (string) $row['product_name'],
                    (string) $row['publication_status'],
                    (string) $row['product_status'],
                    (int) $row['views_count'],
                ];
            }
            $sheets['Products'] = $prodRows;
        }

        if (!empty($report['operations'])) {
            $opRows = [['Stage', 'Count', 'Share (%)']];
            foreach ($report['operations']['order_lifecycle']['stages'] ?? [] as $stage) {
                $opRows[] = [(string) $stage['stage'], (int) $stage['count'], (float) $stage['percent']];
            }
            if (!empty($report['operations']['enquiry_funnel'])) {
                $ef = $report['operations']['enquiry_funnel'];
                $summaryRows[] = ['Operations', 'Enquiries Received', (int) ($ef['received'] ?? 0)];
                $summaryRows[] = ['Operations', 'Enquiry Response Rate (%)', (float) ($ef['response_rate'] ?? 0)];
            }
            $sheets['Operations'] = $opRows;
        }

        if (!empty($report['engagement'])) {
            $m = $report['engagement']['metrics'] ?? [];
            $summaryRows[] = ['Engagement', 'Product Views', (int) ($m['product_views']['total'] ?? 0)];
            $summaryRows[] = ['Engagement', 'Promotion Views', (int) ($m['promotion_views']['total'] ?? 0)];
            $summaryRows[] = ['Engagement', 'WhatsApp Initiations', (int) ($m['whatsapp_initiations']['total'] ?? 0)];
        }

        return ['Summary' => $summaryRows] + $sheets;
    }

    private static function periodLabel(array $report): string
    {
        $from = $report['date_from'] ?? null;
        $to = $report['date_to'] ?? null;
        if ($from && $to) {
            return "{$from} to {$to} (inclusive)";
        }
        return 'All recorded activity';
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function pdfEscape(string $value): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $value) ?? '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }
}
