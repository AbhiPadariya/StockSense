<?php
// includes/ExportHelper.php - Unified CSV, PDF & Adjustable Print Helpers for StockSense

require_once __DIR__ . '/SimplePdf.php';

/**
 * Normalize CSV cell value cleanly (preserving negative numbers while guarding spreadsheet formulas).
 */
function csvCellValue($val): string {
    if ($val === null) return '';
    $str = trim((string)$val);
    if ($str === '' || $str === '-') return $str;
    // Guard spreadsheet formulas while keeping plain negative numbers, phone numbers (+91...), and '-' clean
    if (in_array($str[0], ['=', '@'], true) || preg_match('/^[+-][^0-9\s]/', $str) === 1) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Stream a clean UTF-8 BOM Excel-compatible CSV download with optional metadata & totals rows.
 */
function exportStructuredCsv(
    string $filename,
    array $headers,
    array $rows,
    array $metaHeader = [],
    array $summaryFooterRows = []
): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    header('Cache-Control: private, max-age=0, must-revalidate');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM so Microsoft Excel properly renders ₹ and UTF-8 characters
    fwrite($out, "\xEF\xBB\xBF");

    if (!empty($metaHeader)) {
        foreach ($metaHeader as $metaRow) {
            fputcsv($out, array_map('csvCellValue', $metaRow));
        }
        fputcsv($out, []); // Blank separator row
    }

    if (!empty($headers)) {
        fputcsv($out, array_map('csvCellValue', $headers));
    }

    foreach ($rows as $row) {
        fputcsv($out, array_map('csvCellValue', $row));
    }

    if (!empty($summaryFooterRows)) {
        fputcsv($out, []); // Blank separator row
        foreach ($summaryFooterRows as $sRow) {
            fputcsv($out, array_map('csvCellValue', $sRow));
        }
    }

    fclose($out);
    exit;
}

/**
 * Format currency safely for WinAnsi PDF fonts.
 */
function pdfCurrency($amount, array $business = []): string {
    $sym = $business['currency_symbol'] ?? '₹';
    if ($sym === '₹') {
        $sym = 'Rs. ';
    }
    $val = (float)($amount ?? 0);
    return $sym . number_format($val, 2, '.', ',');
}

/**
 * Parse adjustable print/export parameters from GET request with sensible defaults.
 */
function parsePdfExportOptions(array $defaults = []): array {
    $opts = [
        'paper'               => trim($_GET['paper'] ?? ($defaults['paper'] ?? 'a4_p')),
        'density'             => trim($_GET['density'] ?? ($defaults['density'] ?? 'normal')),
        'show_sku'            => ($_GET['show_sku'] ?? ($defaults['show_sku'] ?? '1')) === '1',
        'show_category'       => ($_GET['show_category'] ?? ($defaults['show_category'] ?? '0')) === '1',
        'show_landed'         => ($_GET['show_landed'] ?? ($defaults['show_landed'] ?? '1')) === '1',
        'show_retail'         => ($_GET['show_retail'] ?? ($defaults['show_retail'] ?? '0')) === '1',
        'show_supplier_extra' => ($_GET['show_supplier_extra'] ?? ($defaults['show_supplier_extra'] ?? '1')) === '1',
        'show_customer_extra' => ($_GET['show_customer_extra'] ?? ($defaults['show_customer_extra'] ?? '1')) === '1',
        'show_payments'       => ($_GET['show_payments'] ?? ($defaults['show_payments'] ?? '1')) === '1',
        'show_notes'          => ($_GET['show_notes'] ?? ($defaults['show_notes'] ?? '1')) === '1',
        'show_summary'        => ($_GET['show_summary'] ?? ($defaults['show_summary'] ?? '1')) === '1',
        'show_signatures'     => ($_GET['show_signatures'] ?? ($defaults['show_signatures'] ?? '1')) === '1',
    ];
    if (!in_array($opts['paper'], ['a4_p', 'a4_l', 'thermal'], true)) {
        $opts['paper'] = 'a4_p';
    }
    if (!in_array($opts['density'], ['normal', 'compact'], true)) {
        $opts['density'] = 'normal';
    }
    return $opts;
}

/**
 * Build configured StockSensePdf instance from parsed options.
 */
function createPdfFromOptions(array $opts): StockSensePdf {
    $dense = ($opts['density'] === 'compact');
    if ($opts['paper'] === 'a4_l') {
        return new StockSensePdf('L', 'A4', $dense);
    }
    if ($opts['paper'] === 'thermal') {
        return new StockSensePdf('P', 'THERMAL80', true);
    }
    return new StockSensePdf('P', 'A4', $dense);
}

/**
 * Build and download a real binary PDF for a Purchase Order Bill (PO Bill).
 */
function exportPurchaseBillPdf(array $business, array $purchase, array $items, array $payments, array $opts): void {
    $pdf = createPdfFromOptions($opts);
    $pdf->setFooterMeta($business['name'] ?? APP_NAME, 'Purchase Order #' . ($purchase['invoice_no'] ?? ''));
    $pdf->addPage();

    $statusMap = [
        'paid'    => 'SETTLED / FULLY PAID',
        'partial' => 'PARTIALLY PAID',
        'unpaid'  => 'UNPAID CREDIT'
    ];
    $statusLabel = $statusMap[$purchase['payment_status']] ?? strtoupper((string)$purchase['payment_status']);

    $pdf->drawDocumentHeader(
        $business,
        'PURCHASE ORDER BILL',
        'Inward Stock & Supplier Consignment',
        [
            'PO / Bill #: ' . $purchase['invoice_no'],
            'Purchase Date: ' . formatDate($purchase['purchase_date']),
            'Payment Mode: ' . ($purchase['payment_method'] ?: 'Cash')
        ]
    );

    // Supplier & Settlement Status Boxes
    $supLines = [
        $purchase['supplier_company'] ?: $purchase['supplier_name'] ?: 'Vendor',
    ];
    if (!empty($purchase['supplier_name']) && $purchase['supplier_company'] && $purchase['supplier_name'] !== $purchase['supplier_company']) {
        $supLines[] = 'Contact: ' . $purchase['supplier_name'];
    }
    if ($opts['show_supplier_extra']) {
        if (!empty($purchase['supplier_phone']))   $supLines[] = 'Mobile: ' . $purchase['supplier_phone'];
        if (!empty($purchase['supplier_email']))   $supLines[] = 'Email: ' . $purchase['supplier_email'];
        if (!empty($purchase['supplier_gstin']))   $supLines[] = 'GSTIN: ' . $purchase['supplier_gstin'];
        if (!empty($purchase['supplier_address'])) $supLines[] = 'Address: ' . $purchase['supplier_address'];
    }

    $due = (float)$purchase['due_amount'];
    $statusLines = [
        'Status: ' . $statusLabel,
        'Total Amount: ' . pdfCurrency($purchase['total_amount'], $business),
        'Paid Amount: ' . pdfCurrency($purchase['paid_amount'], $business),
        'Balance Due: ' . pdfCurrency($due, $business)
    ];
    if ($due > 0 && !empty($purchase['due_date'])) {
        $statusLines[] = 'Due Date: ' . formatDate($purchase['due_date']);
    }

    $pdf->drawTwoColumnBoxes('Supplier / Vendor Details', $supLines, 'Bill Settlement Status', $statusLines);

    // Dynamic Adjustable Item Columns
    $columns = [
        ['label' => '#', 'weight' => $pdf->isThermal() ? 6 : 5, 'align' => 'C'],
        ['label' => 'Product / Item', 'weight' => $pdf->isThermal() ? 38 : 30, 'align' => 'L'],
    ];
    if ($opts['show_sku'] && !$pdf->isThermal()) {
        $columns[] = ['label' => 'SKU', 'weight' => 14, 'align' => 'L'];
    }
    if ($opts['show_category'] && !$pdf->isThermal()) {
        $columns[] = ['label' => 'Category', 'weight' => 14, 'align' => 'L'];
    }
    $columns[] = ['label' => 'Qty', 'weight' => $pdf->isThermal() ? 14 : 12, 'align' => 'C'];
    $columns[] = ['label' => 'Rate', 'weight' => $pdf->isThermal() ? 20 : 13, 'align' => 'R'];
    if ($opts['show_landed'] && !$pdf->isThermal()) {
        $columns[] = ['label' => 'Landed/Unit', 'weight' => 13, 'align' => 'R'];
    }
    if ($opts['show_retail'] && !$pdf->isThermal()) {
        $columns[] = ['label' => 'Retail Price', 'weight' => 13, 'align' => 'R'];
    }
    $columns[] = ['label' => 'Total', 'weight' => $pdf->isThermal() ? 22 : 16, 'align' => 'R'];

    $tableRows = [];
    $totalQty = 0.0;
    $sumSubtotals = 0.0;
    foreach ($items as $idx => $item) {
        $qty = (float)$item['quantity'];
        $sub = (float)$item['subtotal'];
        $totalQty += $qty;
        $sumSubtotals += $sub;

        $desc = $item['item_name'];
        if ($pdf->isThermal() && $opts['show_sku'] && !empty($item['product_sku'])) {
            $desc .= ' [' . $item['product_sku'] . ']';
        }

        $row = [
            (string)($idx + 1),
            $desc
        ];
        if ($opts['show_sku'] && !$pdf->isThermal()) {
            $row[] = $item['product_sku'] ?: '-';
        }
        if ($opts['show_category'] && !$pdf->isThermal()) {
            $row[] = $item['category_name'] ?: '-';
        }
        $row[] = formatQty($qty, $item['item_unit']);
        $row[] = pdfCurrency($item['unit_price'], $business);
        if ($opts['show_landed'] && !$pdf->isThermal()) {
            $landed = (!empty($item['landed_cost']) && (float)$item['landed_cost'] > 0) ? (float)$item['landed_cost'] : (float)$item['unit_price'];
            $row[] = pdfCurrency($landed, $business);
        }
        if ($opts['show_retail'] && !$pdf->isThermal()) {
            $sp = (!empty($item['selling_price']) && (float)$item['selling_price'] > 0) ? pdfCurrency($item['selling_price'], $business) : '-';
            $row[] = $sp;
        }
        $row[] = pdfCurrency($sub, $business);
        $tableRows[] = $row;
    }

    // Build Totals Footer Row matching column count
    $totalsRow = array_fill(0, count($columns), '');
    $totalsRow[0] = '';
    $totalsRow[1] = 'Items Total (' . count($items) . ')';
    $totalsRow[count($columns) - 1] = pdfCurrency($sumSubtotals > 0 ? $sumSubtotals : $purchase['subtotal'], $business);

    $pdf->drawTable($columns, $tableRows, [
        'totalsRow' => !empty($items) ? $totalsRow : [],
        'emptyText' => 'Lump-sum consignment record with no itemized rows.'
    ]);

    // Summary Totals Block
    $summaryRows = [];
    if ((float)$purchase['subtotal'] > 0) {
        $summaryRows[] = ['label' => 'Wholesale Subtotal', 'value' => pdfCurrency($purchase['subtotal'], $business)];
    }
    if ((float)$purchase['additional_cost'] > 0) {
        $summaryRows[] = ['label' => 'Freight / Extra Charges', 'value' => '+ ' . pdfCurrency($purchase['additional_cost'], $business)];
    }
    if ((float)$purchase['tax_amount'] > 0) {
        $summaryRows[] = ['label' => 'Additional Tax / Surcharge', 'value' => '+ ' . pdfCurrency($purchase['tax_amount'], $business)];
    }
    $summaryRows[] = ['label' => 'Total Purchase Cost', 'value' => pdfCurrency($purchase['total_amount'], $business), 'bold' => true];
    $summaryRows[] = ['label' => 'Paid to Date', 'value' => '- ' . pdfCurrency($purchase['paid_amount'], $business), 'color' => 'success'];
    $summaryRows[] = [
        'label' => 'Outstanding Due',
        'value' => pdfCurrency($due, $business),
        'highlight' => true,
        'color' => $due > 0 ? 'danger' : 'success'
    ];
    $pdf->drawSummaryBlock($summaryRows);

    // Optional Payments History
    if ($opts['show_payments'] && !empty($payments)) {
        $pdf->drawSectionHeading('Payment Disbursement History');
        $payCols = [
            ['label' => 'Date', 'weight' => 18, 'align' => 'L'],
            ['label' => 'Mode', 'weight' => 18, 'align' => 'L'],
            ['label' => 'Reference #', 'weight' => 22, 'align' => 'L'],
            ['label' => 'Remarks', 'weight' => 24, 'align' => 'L'],
            ['label' => 'Amount', 'weight' => 18, 'align' => 'R'],
        ];
        $payRows = [];
        foreach ($payments as $p) {
            $payRows[] = [
                formatDate($p['payment_date']),
                $p['payment_method'],
                $p['reference_no'] ?: '-',
                $p['notes'] ?: '-',
                pdfCurrency($p['amount'], $business)
            ];
        }
        $payTotalRow = ['', '', '', 'Total Paid:', pdfCurrency($purchase['paid_amount'], $business)];
        $pdf->drawTable($payCols, $payRows, ['totalsRow' => $payTotalRow]);
    }

    if ($opts['show_notes']) {
        if (!empty($purchase['notes'])) {
            $pdf->drawNoteBox('PO Notes', $purchase['notes'], 'info');
        }
        $pdf->drawNoteBox(
            'Stock Verification',
            'Purchased quantities are added to inventory upon bill confirmation. Subsequent payments update accounts payable without duplicating stock.',
            'success'
        );
    }

    if ($opts['show_signatures']) {
        $pdf->drawSignatures('Supplier / Vendor Signature', 'Store Receiver / Authorized Signatory');
    }

    $pdf->output('StockSense_PO_' . $purchase['invoice_no'] . '.pdf');
}

/**
 * Build and download a real binary PDF for a Customer Sales Tax Invoice.
 */
function exportSaleInvoicePdf(array $business, array $sale, array $items, array $opts): void {
    $pdf = createPdfFromOptions($opts);
    $pdf->setFooterMeta($business['name'] ?? APP_NAME, 'Tax Invoice #' . ($sale['invoice_no'] ?? ''));
    $pdf->addPage();

    $pdf->drawDocumentHeader(
        $business,
        'TAX INVOICE',
        'Customer Sales Receipt',
        [
            'Invoice No: ' . $sale['invoice_no'],
            'Date: ' . formatDate($sale['sale_date']),
            'Payment: ' . ($sale['payment_method'] ?: 'Cash') . ' (Paid)'
        ]
    );

    $custLines = [
        $sale['customer_name'] ?: 'Walk-in Customer'
    ];
    if ($opts['show_customer_extra']) {
        if (!empty($sale['customer_phone']))   $custLines[] = 'Mobile: ' . $sale['customer_phone'];
        if (!empty($sale['customer_email']))   $custLines[] = 'Email: ' . $sale['customer_email'];
        if (!empty($sale['customer_address'])) $custLines[] = 'Address: ' . $sale['customer_address'];
    }

    $payLines = [
        'Status: PAID IN FULL',
        'Payment Mode: ' . ($sale['payment_method'] ?: 'Cash'),
        'Grand Total: ' . pdfCurrency($sale['total_amount'], $business)
    ];

    $pdf->drawTwoColumnBoxes('Billed To Customer', $custLines, 'Payment Details', $payLines);

    // Dynamic Adjustable Item Columns
    $columns = [
        ['label' => '#', 'weight' => $pdf->isThermal() ? 7 : 6, 'align' => 'C'],
        ['label' => 'Item Description', 'weight' => $pdf->isThermal() ? 40 : 40, 'align' => 'L'],
    ];
    if ($opts['show_sku'] && !$pdf->isThermal()) {
        $columns[] = ['label' => 'SKU', 'weight' => 16, 'align' => 'L'];
    }
    if ($opts['show_category'] && !$pdf->isThermal()) {
        $columns[] = ['label' => 'Category', 'weight' => 14, 'align' => 'L'];
    }
    $columns[] = ['label' => 'Qty', 'weight' => $pdf->isThermal() ? 16 : 14, 'align' => 'C'];
    $columns[] = ['label' => 'Rate', 'weight' => $pdf->isThermal() ? 18 : 15, 'align' => 'R'];
    $columns[] = ['label' => 'Total', 'weight' => $pdf->isThermal() ? 22 : 17, 'align' => 'R'];

    $tableRows = [];
    foreach ($items as $idx => $item) {
        $desc = $item['product_name'];
        if ($pdf->isThermal() && $opts['show_sku'] && !empty($item['product_sku'])) {
            $desc .= ' [' . $item['product_sku'] . ']';
        }
        $row = [
            (string)($idx + 1),
            $desc
        ];
        if ($opts['show_sku'] && !$pdf->isThermal()) {
            $row[] = $item['product_sku'] ?: '-';
        }
        if ($opts['show_category'] && !$pdf->isThermal()) {
            $row[] = $item['category_name'] ?: '-';
        }
        $row[] = formatQty($item['quantity'], $item['unit']);
        $row[] = pdfCurrency($item['unit_price'], $business);
        $row[] = pdfCurrency($item['subtotal'], $business);
        $tableRows[] = $row;
    }

    $totalsRow = array_fill(0, count($columns), '');
    $totalsRow[1] = 'Items (' . count($items) . ')';
    $totalsRow[count($columns) - 1] = pdfCurrency($sale['subtotal'], $business);

    $pdf->drawTable($columns, $tableRows, [
        'totalsRow' => !empty($items) ? $totalsRow : [],
        'emptyText' => 'No line items found on this invoice.'
    ]);

    $summaryRows = [
        ['label' => 'Subtotal', 'value' => pdfCurrency($sale['subtotal'], $business)],
    ];
    if ((float)$sale['discount'] > 0) {
        $summaryRows[] = [
            'label' => 'Discount (' . (float)$sale['discount_percent'] . '%)',
            'value' => '- ' . pdfCurrency($sale['discount'], $business),
            'color' => 'danger'
        ];
    }
    if ((float)$sale['tax'] > 0) {
        $summaryRows[] = [
            'label' => 'GST Tax (' . (float)$sale['tax_percent'] . '%)',
            'value' => '+ ' . pdfCurrency($sale['tax'], $business)
        ];
    }
    $summaryRows[] = [
        'label' => 'Grand Total',
        'value' => pdfCurrency($sale['total_amount'], $business),
        'highlight' => true
    ];
    $pdf->drawSummaryBlock($summaryRows);

    if ($opts['show_notes']) {
        if (!empty($sale['notes'])) {
            $pdf->drawNoteBox('Invoice Note', $sale['notes'], 'info');
        }
        $footerNote = $business['invoice_note'] ?: 'Thank you for shopping with us! Goods once sold can be exchanged within 7 days with original invoice.';
        $pdf->drawNoteBox('Terms', $footerNote, 'info');
    }

    if ($opts['show_signatures']) {
        $pdf->drawSignatures('Customer Signature', 'Authorized Store Signatory');
    }

    $pdf->output('StockSense_Invoice_' . $sale['invoice_no'] . '.pdf');
}

/**
 * Universal PDF builder for Reports and Ledgers.
 */
function exportReportPdf(
    array $business,
    string $title,
    string $subtitle,
    array $kpis,
    array $columns,
    array $rows,
    array $opts,
    array $totalsRow = [],
    string $filename = 'StockSense_Report.pdf',
    string $noteText = ''
): void {
    $pdf = createPdfFromOptions($opts);
    $pdf->setFooterMeta($business['name'] ?? APP_NAME, $title);
    $pdf->addPage();

    $pdf->drawDocumentHeader(
        $business,
        strtoupper($title),
        $subtitle,
        [
            'Generated: ' . date('d M Y, h:i A'),
            'Records: ' . count($rows)
        ]
    );

    if ($opts['show_summary'] && !empty($kpis)) {
        $pdf->drawKpiStrip($kpis);
    }

    $pdf->drawTable($columns, $rows, [
        'totalsRow' => $totalsRow,
        'emptyText' => 'No matching records found for the selected criteria.'
    ]);

    if ($opts['show_notes'] && $noteText !== '') {
        $pdf->drawNoteBox('Report Notes', $noteText, 'info');
    }

    $pdf->output($filename);
}
