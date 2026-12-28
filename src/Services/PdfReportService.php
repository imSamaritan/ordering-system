<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Timezone;
use DateTimeImmutable;
use DateTimeZone;
use Dompdf\Dompdf;
use Dompdf\Options;

final class PdfReportService
{
    public function __construct(
        private readonly string $appName = 'Produce & Inventory Ordering System',
        private readonly string $currencySymbol = 'R',
        private readonly string $currency = 'ZAR',
        private readonly string $timezone = Timezone::DEFAULT_TIMEZONE
    ) {
    }

    /**
     * Renders a customer order statement PDF (binary string) using Dompdf.
     *
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $orders Orders with nested 'items'
     * @param array<string, mixed> $meta
     */
    public function generateCustomerStatementPdf(array $user, array $orders, array $meta = []): string
    {
        $html = $this->renderCustomerStatementHtml($user, $orders, $meta);

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Builds self-contained HTML for the customer PDF statement.
     *
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $orders
     * @param array<string, mixed> $meta
     */
    public function renderCustomerStatementHtml(array $user, array $orders, array $meta = []): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $fmtMoney = fn (float $amount): string => $this->currencySymbol . number_format($amount, 2, '.', ',');

        $title = (string) ($meta['title'] ?? 'Customer Order Statement (Complete / Delivered & Declined)');
        $resolvedTz = Timezone::resolve($this->timezone);
        $defaultGeneratedAt = (new DateTimeImmutable('now', new DateTimeZone($resolvedTz)))->format('Y-m-d H:i')
            . ' ' . Timezone::label($resolvedTz);
        $generatedAt = (string) ($meta['generated_at'] ?? $defaultGeneratedAt);
        $dateFrom = (string) ($meta['date_from'] ?? '');
        $dateTo = (string) ($meta['date_to'] ?? '');
        $orderNumberFilter = (string) ($meta['order_number'] ?? '');
        $poNumberFilter = (string) ($meta['po_number'] ?? '');
        $scopeLabel = (string) ($meta['scope_label'] ?? 'Complete / Delivered & Declined');

        $deliveredCount = 0;
        $deliveredSpend = 0.0;
        $declinedCount = 0;
        $declinedTotal = 0.0;
        $otherCount = 0;
        $otherTotal = 0.0;
        $grandTotal = 0.0;

        foreach ($orders as $order) {
            $status = (string) ($order['status'] ?? '');
            $amount = (float) ($order['total_amount'] ?? 0);
            $grandTotal += $amount;

            if ($status === 'delivered') {
                $deliveredCount++;
                $deliveredSpend += $amount;
            } elseif ($status === 'declined') {
                $declinedCount++;
                $declinedTotal += $amount;
            } else {
                $otherCount++;
                $otherTotal += $amount;
            }
        }

        $periodText = 'All Dates';
        if ($dateFrom !== '' && $dateTo !== '') {
            $periodText = "{$dateFrom} to {$dateTo}";
        } elseif ($dateFrom !== '') {
            $periodText = "From {$dateFrom}";
        } elseif ($dateTo !== '') {
            $periodText = "Up to {$dateTo}";
        }

        $accountName = trim((string) ($user['company_name'] ?? ''));
        $contactName = (string) ($user['contact_name'] ?? 'Customer');
        $displayAccount = $accountName !== '' ? "{$accountName} ({$contactName})" : $contactName;
        $email = (string) ($user['email'] ?? '');
        $phone = (string) ($user['phone'] ?? '—');
        $location = (string) ($user['location'] ?? '—');

        $ordersHtml = '';
        if ($orders === []) {
            $ordersHtml = '<div class="empty-box">No orders matched the selected statement filters.</div>';
        } else {
            foreach ($orders as $order) {
                $status = (string) ($order['status'] ?? 'pending');
                $badgeClass = match ($status) {
                    'delivered' => 'badge-delivered',
                    'declined' => 'badge-declined',
                    'cancelled' => 'badge-cancelled',
                    'shipping' => 'badge-shipping',
                    'in_progress' => 'badge-progress',
                    'received' => 'badge-received',
                    default => 'badge-pending',
                };
                $statusLabel = match ($status) {
                    'delivered' => 'Delivered (Complete)',
                    'declined' => 'Declined',
                    'cancelled' => 'Cancelled',
                    'shipping' => 'Shipping',
                    'in_progress' => 'Picking',
                    'received' => 'Received',
                    default => 'Pending',
                };

                $rowsHtml = '';
                /** @var list<array<string, mixed>> $items */
                $items = is_array($order['items'] ?? null) ? $order['items'] : [];
                foreach ($items as $item) {
                    $qty = (float) ($item['quantity'] ?? 0);
                    $unitName = (string) ($item['unit_name_snapshot'] ?? 'Unit');
                    $qtyDisplay = strtolower($unitName) === 'kg'
                        ? number_format($qty, 1, '.', '') . ' kg'
                        : number_format($qty, 0, '.', '') . ' ' . $unitName;

                    $rowsHtml .= '<tr>'
                        . '<td>' . $e((string) ($item['product_name_snapshot'] ?? '')) . '</td>'
                        . '<td class="num">' . $e($qtyDisplay) . '</td>'
                        . '<td class="num">' . $e($fmtMoney((float) ($item['unit_price_snapshot'] ?? 0))) . '</td>'
                        . '<td class="num">' . $e($fmtMoney((float) ($item['line_total'] ?? 0))) . '</td>'
                        . '</tr>';
                }

                $metaParts = [];
                if (!empty($order['po_number'])) {
                    $metaParts[] = '<strong>PO #:</strong> ' . $e((string) $order['po_number']);
                }
                if (!empty($order['requested_delivery_date'])) {
                    $metaParts[] = '<strong>Requested Delivery:</strong> ' . $e((string) $order['requested_delivery_date']);
                }
                $orderMetaHtml = $metaParts !== []
                    ? '<div class="order-date">' . implode(' &nbsp;&middot;&nbsp; ', $metaParts) . '</div>'
                    : '';

                $notesHtml = '';
                if (!empty($order['notes'])) {
                    $notesHtml = '<div class="order-notes"><strong>Notes:</strong> ' . $e((string) $order['notes']) . '</div>';
                }

                $ordersHtml .= '<div class="order-card">'
                    . '<table class="order-header-table"><tr>'
                    . '<td><span class="order-num">' . $e((string) ($order['order_number'] ?? '')) . '</span>'
                    . '<div class="order-date">Ordered: ' . $e((string) ($order['ordered_at'] ?? '')) . '</div>'
                    . $orderMetaHtml . '</td>'
                    . '<td class="right"><span class="badge ' . $badgeClass . '">' . $e($statusLabel) . '</span>'
                    . '<div class="order-total">' . $e($fmtMoney((float) ($order['total_amount'] ?? 0))) . '</div></td>'
                    . '</tr></table>'
                    . '<table class="items-table">'
                    . '<thead><tr><th>Item Description</th><th class="num">Quantity</th><th class="num">Unit Price</th><th class="num">Line Total</th></tr></thead>'
                    . '<tbody>' . $rowsHtml . '</tbody>'
                    . '</table>'
                    . $notesHtml
                    . '</div>';
            }
        }

        $orderFilterRow = $orderNumberFilter !== ''
            ? '<tr><td class="label">Order # Filter:</td><td>' . $e($orderNumberFilter) . '</td></tr>'
            : '';
        if ($poNumberFilter !== '') {
            $orderFilterRow .= '<tr><td class="label">PO # Filter:</td><td>' . $e($poNumberFilter) . '</td></tr>';
        }

        $otherSummaryCol = $otherCount > 0
            ? '<td class="summary-cell"><div class="summary-label">Other Active (' . $otherCount . ')</div><div class="summary-val">' . $e($fmtMoney($otherTotal)) . '</div></td>'
            : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{$e($title)}</title>
<style>
    @page { margin: 18mm 15mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1c1917; line-height: 1.4; }
    .header { border-bottom: 2px solid #065f46; padding-bottom: 10px; margin-bottom: 14px; }
    .header-table { width: 100%; border-collapse: collapse; }
    .brand { font-size: 16px; font-weight: bold; color: #065f46; }
    .doc-title { font-size: 12px; font-weight: bold; color: #292524; margin-top: 2px; }
    .meta-right { text-align: right; font-size: 9px; color: #57534e; }
    .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .info-box { width: 50%; vertical-align: top; background: #fafaf9; border: 1px solid #e7e5e4; padding: 8px 10px; }
    .info-box h3 { margin: 0 0 5px 0; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: #065f46; }
    .kv-table { width: 100%; border-collapse: collapse; font-size: 9.5px; }
    .kv-table td { padding: 1.5px 0; }
    .kv-table td.label { color: #57534e; width: 34%; font-weight: bold; }
    .summary-table { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 14px -6px; }
    .summary-cell { background: #f5f5f4; border: 1px solid #d6d3d1; padding: 8px 10px; text-align: left; }
    .summary-cell.highlight { background: #ecfdf5; border-color: #a7f3d0; }
    .summary-label { font-size: 8.5px; text-transform: uppercase; color: #57534e; font-weight: bold; }
    .summary-val { font-size: 13px; font-weight: bold; color: #1c1917; margin-top: 2px; }
    .summary-cell.highlight .summary-val { color: #065f46; }
    .order-card { border: 1px solid #d6d3d1; margin-bottom: 12px; page-break-inside: avoid; }
    .order-header-table { width: 100%; border-collapse: collapse; background: #f5f5f4; border-bottom: 1px solid #d6d3d1; }
    .order-header-table td { padding: 7px 10px; vertical-align: middle; }
    .order-num { font-size: 11px; font-weight: bold; color: #1c1917; }
    .order-date { font-size: 8.5px; color: #57534e; margin-top: 1px; }
    .order-total { font-size: 11px; font-weight: bold; color: #065f46; margin-top: 3px; }
    .right { text-align: right; }
    .badge { display: inline-block; padding: 2px 7px; font-size: 8px; font-weight: bold; border-radius: 3px; text-transform: uppercase; }
    .badge-delivered { background: #d1fae5; color: #065f46; }
    .badge-declined { background: #fee2e2; color: #991b1b; }
    .badge-cancelled { background: #f1f5f9; color: #475569; }
    .badge-shipping { background: #e0e7ff; color: #3730a3; }
    .badge-progress { background: #dbeafe; color: #1e40af; }
    .badge-received { background: #fef3c7; color: #92400e; }
    .badge-pending { background: #e7e5e4; color: #44403c; }
    .items-table { width: 100%; border-collapse: collapse; font-size: 9px; }
    .items-table th { text-align: left; background: #fafaf9; color: #57534e; padding: 5px 10px; border-bottom: 1px solid #e7e5e4; font-weight: bold; }
    .items-table td { padding: 5px 10px; border-bottom: 1px solid #f5f5f4; }
    .items-table th.num, .items-table td.num { text-align: right; }
    .order-notes { padding: 6px 10px; font-size: 8.5px; color: #57534e; background: #fafaf9; border-top: 1px solid #e7e5e4; }
    .empty-box { padding: 24px; text-align: center; border: 1px dashed #d6d3d1; color: #78716c; font-size: 10.5px; }
    .footer { margin-top: 16px; border-top: 1px solid #e7e5e4; padding-top: 6px; font-size: 8px; color: #78716c; text-align: center; }
</style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="brand">{$e($this->appName)}</div>
                    <div class="doc-title">{$e($title)}</div>
                </td>
                <td class="meta-right">
                    <div><strong>Generated:</strong> {$e($generatedAt)}</div>
                    <div><strong>Currency:</strong> {$e($this->currency)} ({$e($this->currencySymbol)})</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="info-grid">
        <tr>
            <td class="info-box">
                <h3>Account Details</h3>
                <table class="kv-table">
                    <tr><td class="label">Account:</td><td>{$e($displayAccount)}</td></tr>
                    <tr><td class="label">Email:</td><td>{$e($email)}</td></tr>
                    <tr><td class="label">Phone:</td><td>{$e($phone)}</td></tr>
                    <tr><td class="label">Location:</td><td>{$e($location)}</td></tr>
                </table>
            </td>
            <td class="info-box">
                <h3>Statement Scope</h3>
                <table class="kv-table">
                    <tr><td class="label">Status Scope:</td><td>{$e($scopeLabel)}</td></tr>
                    <tr><td class="label">Date Period:</td><td>{$e($periodText)}</td></tr>
                    {$orderFilterRow}
                    <tr><td class="label">Total Invoices:</td><td>{$e((string) count($orders))}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td class="summary-cell highlight">
                <div class="summary-label">Delivered Spend ({$deliveredCount})</div>
                <div class="summary-val">{$e($fmtMoney($deliveredSpend))}</div>
            </td>
            <td class="summary-cell">
                <div class="summary-label">Declined Total ({$declinedCount})</div>
                <div class="summary-val">{$e($fmtMoney($declinedTotal))}</div>
            </td>
            {$otherSummaryCol}
            <td class="summary-cell">
                <div class="summary-label">Statement Total ({$e((string) count($orders))})</div>
                <div class="summary-val">{$e($fmtMoney($grandTotal))}</div>
            </td>
        </tr>
    </table>

    {$ordersHtml}

    <div class="footer">
        {$e($this->appName)} &middot; Generated on {$e($generatedAt)} &middot; All amounts in {$e($this->currency)} ({$e($this->currencySymbol)}).
    </div>
</body>
</html>
HTML;
    }

    /**
     * Renders a blind single-order Packing Slip PDF (binary string) using Dompdf.
     * Deliberately omits all prices and currency totals for warehouse picking/packing.
     *
     * @param array<string, mixed> $order Order detail with nested 'customer' and 'items'
     * @param array<string, mixed> $meta
     */
    public function generatePackingSlipPdf(array $order, array $meta = []): string
    {
        $html = $this->renderPackingSlipHtml($order, $meta);

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Builds self-contained HTML for a blind warehouse Packing Slip (no prices).
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $meta
     */
    public function renderPackingSlipHtml(array $order, array $meta = []): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $resolvedTz = Timezone::resolve($this->timezone);
        $defaultGeneratedAt = (new DateTimeImmutable('now', new DateTimeZone($resolvedTz)))->format('Y-m-d H:i')
            . ' ' . Timezone::label($resolvedTz);
        $generatedAt = (string) ($meta['generated_at'] ?? $defaultGeneratedAt);

        $orderNumber = (string) ($order['order_number'] ?? '');
        $status = (string) ($order['status'] ?? 'pending');
        $statusLabel = match ($status) {
            'in_progress' => 'Picking',
            'shipping' => 'Shipping',
            default => ucfirst($status),
        };
        $badgeClass = match ($status) {
            'shipping' => 'badge-shipping',
            'in_progress' => 'badge-progress',
            'received' => 'badge-received',
            default => 'badge-pending',
        };

        /** @var array<string, mixed> $customer */
        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $companyName = trim((string) ($customer['company_name'] ?? ''));
        $contactName = trim((string) ($customer['contact_name'] ?? ''));
        $displayCustomer = $companyName !== ''
            ? ($contactName !== '' && strcasecmp($companyName, $contactName) !== 0
                ? "{$companyName} ({$contactName})"
                : $companyName)
            : ($contactName !== '' ? $contactName : 'Customer');

        $poNumber = trim((string) ($order['po_number'] ?? ''));
        $requestedDeliveryDate = trim((string) ($order['requested_delivery_date'] ?? ''));
        $notes = trim((string) ($order['notes'] ?? ''));

        $poRow = $poNumber !== ''
            ? '<tr><td class="label">PO Number:</td><td><strong>' . $e($poNumber) . '</strong></td></tr>'
            : '';
        $deliveryRow = $requestedDeliveryDate !== ''
            ? '<tr><td class="label">Requested Delivery:</td><td><strong>' . $e($requestedDeliveryDate) . '</strong></td></tr>'
            : '';

        /** @var list<array<string, mixed>> $items */
        $items = is_array($order['items'] ?? null) ? $order['items'] : [];
        $itemRowsHtml = '';
        $lineNumber = 0;

        foreach ($items as $item) {
            $lineNumber++;
            $productName = (string) ($item['product_name_snapshot'] ?? '');
            $unitName = trim((string) ($item['unit_name_snapshot'] ?? ''));
            $qtyRaw = (float) ($item['quantity'] ?? 0);
            $qtyFormatted = rtrim(rtrim(number_format($qtyRaw, 2, '.', ''), '0'), '.');
            if ($qtyFormatted === '' || $qtyFormatted === '-0') {
                $qtyFormatted = '0';
            }

            $qtyDisplay = $unitName !== '' ? "{$qtyFormatted} {$unitName}" : $qtyFormatted;

            $itemRowsHtml .= <<<HTML
<tr>
    <td class="chk-cell"><span class="pick-box"></span></td>
    <td class="line-num">{$lineNumber}</td>
    <td class="item-name">{$e($productName)}</td>
    <td class="qty-cell">{$e($qtyDisplay)}</td>
</tr>
HTML;
        }

        if ($itemRowsHtml === '') {
            $itemRowsHtml = '<tr><td colspan="4" class="empty-cell">No items on this order.</td></tr>';
        }

        $notesBlock = $notes !== ''
            ? '<div class="notes-box"><div class="notes-title">Delivery &amp; Packing Notes</div><div class="notes-body">' . nl2br($e($notes)) . '</div></div>'
            : '';

        $totalLines = count($items);
        $lineLabel = $totalLines === 1 ? '1 line item' : "{$totalLines} line items";

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Packing Slip - {$e($orderNumber)}</title>
<style>
    @page { margin: 18mm 15mm 18mm 15mm; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #1c1917; font-size: 10px; line-height: 1.45; margin: 0; }
    .header { border-bottom: 2px solid #047857; padding-bottom: 10px; margin-bottom: 14px; }
    .header-table { width: 100%; border-collapse: collapse; }
    .header-table td { vertical-align: top; }
    .brand { font-size: 15px; font-weight: bold; color: #047857; letter-spacing: 0.3px; }
    .doc-title { font-size: 13px; font-weight: bold; color: #1c1917; margin-top: 2px; text-transform: uppercase; letter-spacing: 0.6px; }
    .meta-right { text-align: right; font-size: 9px; color: #57534e; }
    .badge { display: inline-block; padding: 3px 8px; border-radius: 10px; font-size: 8.5px; font-weight: bold; text-transform: uppercase; margin-top: 4px; }
    .badge-shipping { background: #e0e7ff; color: #3730a3; }
    .badge-progress { background: #dbeafe; color: #1e40af; }
    .badge-received { background: #fef3c7; color: #92400e; }
    .badge-pending { background: #e7e5e4; color: #44403c; }
    .info-card { width: 100%; border-collapse: collapse; margin-bottom: 14px; border: 1px solid #d6d3d1; background: #fafaf9; }
    .info-card td { padding: 7px 10px; vertical-align: top; }
    .kv-table { width: 100%; border-collapse: collapse; }
    .kv-table td { padding: 3px 4px; font-size: 9.5px; border: none; }
    .kv-table .label { width: 130px; color: #57534e; font-weight: bold; }
    .items-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; border: 1px solid #d6d3d1; }
    .items-table th { background: #f5f5f4; color: #44403c; font-size: 9px; text-transform: uppercase; letter-spacing: 0.4px; padding: 7px 8px; border-bottom: 1.5px solid #d6d3d1; text-align: left; }
    .items-table td { padding: 8px; border-bottom: 1px solid #e7e5e4; font-size: 10px; vertical-align: middle; }
    .items-table th.chk-col, .items-table td.chk-cell { width: 42px; text-align: center; }
    .items-table th.num-col, .items-table td.line-num { width: 32px; text-align: center; color: #78716c; font-size: 9px; }
    .items-table th.qty-col, .items-table td.qty-cell { width: 140px; text-align: right; font-weight: bold; color: #1c1917; }
    .item-name { font-weight: 600; color: #1c1917; }
    .pick-box { display: inline-block; width: 13px; height: 13px; border: 1.5px solid #44403c; border-radius: 2px; background: #ffffff; }
    .empty-cell { text-align: center; color: #78716c; padding: 16px; }
    .summary-bar { text-align: right; font-size: 9.5px; font-weight: bold; color: #44403c; margin-bottom: 14px; }
    .notes-box { border: 1px solid #fde68a; background: #fffbeb; padding: 9px 11px; margin-bottom: 16px; border-radius: 3px; }
    .notes-title { font-size: 8.5px; font-weight: bold; text-transform: uppercase; color: #92400e; margin-bottom: 3px; }
    .notes-body { font-size: 9.5px; color: #451a03; }
    .signoff-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    .signoff-table td { width: 50%; padding: 10px 12px 6px 0; vertical-align: bottom; font-size: 9px; color: #57534e; }
    .sig-line { border-bottom: 1px solid #a8a29e; height: 22px; margin-bottom: 4px; }
    .footer { margin-top: 20px; border-top: 1px solid #e7e5e4; padding-top: 6px; font-size: 8px; color: #78716c; text-align: center; }
</style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="brand">{$e($this->appName)}</div>
                    <div class="doc-title">Packing Slip</div>
                </td>
                <td class="meta-right">
                    <div><strong>Printed:</strong> {$e($generatedAt)}</div>
                    <div><span class="badge {$badgeClass}">{$e($statusLabel)}</span></div>
                </td>
            </tr>
        </table>
    </div>

    <table class="info-card">
        <tr>
            <td>
                <table class="kv-table">
                    <tr><td class="label">Company / Customer:</td><td><strong>{$e($displayCustomer)}</strong></td></tr>
                    <tr><td class="label">Order Invoice #:</td><td><strong>{$e($orderNumber)}</strong></td></tr>
                    {$poRow}
                    {$deliveryRow}
                </table>
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th class="chk-col">Packed</th>
                <th class="num-col">#</th>
                <th>Item</th>
                <th class="qty-col">Quantity &amp; Unit</th>
            </tr>
        </thead>
        <tbody>
            {$itemRowsHtml}
        </tbody>
    </table>

    <div class="summary-bar">Total Items to Pack: {$e($lineLabel)}</div>

    {$notesBlock}

    <table class="signoff-table">
        <tr>
            <td>
                <div class="sig-line"></div>
                <strong>Packed By</strong> &amp; Date / Time
            </td>
            <td>
                <div class="sig-line"></div>
                <strong>Received By</strong> &amp; Signature
            </td>
        </tr>
    </table>

    <div class="footer">
        {$e($this->appName)} &middot; Warehouse Packing Slip (No Prices) &middot; Order {$e($orderNumber)}
    </div>
</body>
</html>
HTML;
    }

    /**
     * Renders a supplier multi-buyer sales ledger or single-buyer account statement PDF using Dompdf.
     *
     * @param list<array<string, mixed>> $orders Orders with nested 'customer' and 'items'
     * @param array<string, mixed> $meta
     */
    public function generateSupplierStatementPdf(array $orders, array $meta = []): string
    {
        $html = $this->renderSupplierStatementHtml($orders, $meta);

        return $this->renderHtmlToPdf($html);
    }

    /**
     * Builds self-contained HTML for a supplier sales ledger or single-buyer account statement.
     *
     * @param list<array<string, mixed>> $orders
     * @param array<string, mixed> $meta
     */
    public function renderSupplierStatementHtml(array $orders, array $meta = []): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $fmtMoney = fn (float $amount): string => $this->currencySymbol . number_format($amount, 2, '.', ',');

        /** @var array<string, mixed>|null $buyer */
        $buyer = is_array($meta['buyer'] ?? null) ? $meta['buyer'] : null;
        $isSingleBuyer = $buyer !== null;

        $defaultTitle = $isSingleBuyer
            ? 'Buyer Account Statement'
            : 'Supplier Sales Ledger Statement';
        $title = (string) ($meta['title'] ?? $defaultTitle);
        $scopeLabel = (string) ($meta['scope_label'] ?? 'All Matched Orders');
        $generatedAt = (string) ($meta['generated_at'] ?? $this->defaultGeneratedAt());

        $dateFrom = (string) ($meta['date_from'] ?? '');
        $dateTo = (string) ($meta['date_to'] ?? '');
        $deliveryScheduleLabel = (string) ($meta['delivery_schedule_label'] ?? '');
        $orderNumberFilter = (string) ($meta['order_number'] ?? '');
        $poNumberFilter = (string) ($meta['po_number'] ?? '');
        $buyerSearchFilter = (string) ($meta['buyer_search'] ?? '');

        $periodText = 'All Dates';
        if ($dateFrom !== '' && $dateTo !== '') {
            $periodText = "{$dateFrom} to {$dateTo}";
        } elseif ($dateFrom !== '') {
            $periodText = "From {$dateFrom}";
        } elseif ($dateTo !== '') {
            $periodText = "Up to {$dateTo}";
        }

        $activeCount = 0;
        $activeRevenue = 0.0;
        $deliveredCount = 0;
        $deliveredRevenue = 0.0;
        $openCount = 0;
        $openRevenue = 0.0;
        $excludedCount = 0;
        $excludedTotal = 0.0;

        foreach ($orders as $order) {
            $status = (string) ($order['status'] ?? 'pending');
            $amount = (float) ($order['total_amount'] ?? 0);

            if ($status === 'delivered') {
                $deliveredCount++;
                $deliveredRevenue += $amount;
                $activeCount++;
                $activeRevenue += $amount;
            } elseif ($status === 'declined' || $status === 'cancelled') {
                $excludedCount++;
                $excludedTotal += $amount;
            } else {
                $openCount++;
                $openRevenue += $amount;
                $activeCount++;
                $activeRevenue += $amount;
            }
        }

        $buyerCardHtml = '';
        if ($isSingleBuyer) {
            $companyName = trim((string) ($buyer['company_name'] ?? ''));
            $contactName = trim((string) ($buyer['contact_name'] ?? 'Buyer'));
            $displayBuyer = $companyName !== '' && strcasecmp($companyName, $contactName) !== 0
                ? "{$companyName} ({$contactName})"
                : ($companyName !== '' ? $companyName : $contactName);
            $buyerEmail = trim((string) ($buyer['email'] ?? '—'));
            $buyerPhone = trim((string) ($buyer['phone'] ?? ''));
            $buyerLocation = trim((string) ($buyer['location'] ?? ''));
            $buyerPhoneDisplay = $buyerPhone !== '' ? $buyerPhone : '—';
            $buyerLocationDisplay = $buyerLocation !== '' ? $buyerLocation : '—';

            $buyerCardHtml = <<<HTML
    <table class="info-table">
        <tr>
            <td style="width: 55%;">
                <div class="section-label">Buyer Account Details</div>
                <div><strong>{$e($displayBuyer)}</strong></div>
                <div>Email: {$e($buyerEmail)}</div>
                <div>Phone: {$e($buyerPhoneDisplay)} &middot; Location: {$e($buyerLocationDisplay)}</div>
            </td>
            <td style="width: 45%;">
                <div class="section-label">Statement Scope</div>
                <div><strong>Scope:</strong> {$e($scopeLabel)}</div>
                <div><strong>Order Period:</strong> {$e($periodText)}</div>
                <div><strong>Currency:</strong> {$e($this->currency)} ({$e($this->currencySymbol)})</div>
            </td>
        </tr>
    </table>
HTML;
        } else {
            $filterChips = [];
            if ($deliveryScheduleLabel !== '') {
                $filterChips[] = 'Delivery: ' . $deliveryScheduleLabel;
            }
            if ($buyerSearchFilter !== '') {
                $filterChips[] = 'Buyer: ' . $buyerSearchFilter;
            }
            if ($orderNumberFilter !== '') {
                $filterChips[] = 'Order #: ' . $orderNumberFilter;
            }
            if ($poNumberFilter !== '') {
                $filterChips[] = 'PO #: ' . $poNumberFilter;
            }
            $filterSummary = $filterChips !== [] ? implode(' &middot; ', array_map($e, $filterChips)) : 'No additional search filters';

            $buyerCardHtml = <<<HTML
    <table class="info-table">
        <tr>
            <td style="width: 55%;">
                <div class="section-label">Statement Scope</div>
                <div><strong>Scope:</strong> {$e($scopeLabel)}</div>
                <div><strong>Order Period:</strong> {$e($periodText)}</div>
                <div><strong>Filters:</strong> {$filterSummary}</div>
            </td>
            <td style="width: 45%;">
                <div class="section-label">Supplier Ledger Metadata</div>
                <div><strong>Matched Orders:</strong> {$e((string) count($orders))}</div>
                <div><strong>Currency:</strong> {$e($this->currency)} ({$e($this->currencySymbol)})</div>
                <div><strong>Generated:</strong> {$e($generatedAt)}</div>
            </td>
        </tr>
    </table>
HTML;
        }

        $ordersHtml = '';
        if ($orders === []) {
            $ordersHtml = '<div class="empty-box">No orders matched the selected supplier statement filters.</div>';
        } else {
            foreach ($orders as $order) {
                $status = (string) ($order['status'] ?? 'pending');
                $statusLabel = match ($status) {
                    'in_progress' => 'Picking',
                    'shipping' => 'Shipping',
                    default => ucfirst($status),
                };
                $badgeClass = match ($status) {
                    'delivered' => 'badge-delivered',
                    'declined' => 'badge-declined',
                    'cancelled' => 'badge-cancelled',
                    'shipping' => 'badge-shipping',
                    'in_progress' => 'badge-progress',
                    'received' => 'badge-received',
                    default => 'badge-pending',
                };

                /** @var array<string, mixed> $customer */
                $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
                $custCompany = trim((string) ($customer['company_name'] ?? ''));
                $custContact = trim((string) ($customer['contact_name'] ?? 'Customer'));
                $custDisplay = $custCompany !== '' && strcasecmp($custCompany, $custContact) !== 0
                    ? "{$custCompany} ({$custContact})"
                    : ($custCompany !== '' ? $custCompany : $custContact);

                $orderNumber = (string) ($order['order_number'] ?? '');
                $orderedAt = (string) ($order['ordered_at'] ?? '');
                $poNumber = trim((string) ($order['po_number'] ?? ''));
                $requestedDelivery = trim((string) ($order['requested_delivery_date'] ?? ''));
                $orderTotal = (float) ($order['total_amount'] ?? 0);

                $metaParts = [];
                if (!$isSingleBuyer) {
                    $metaParts[] = '<strong>Buyer:</strong> ' . $e($custDisplay);
                }
                $metaParts[] = '<strong>Date:</strong> ' . $e($orderedAt);
                if ($poNumber !== '') {
                    $metaParts[] = '<strong>PO #:</strong> ' . $e($poNumber);
                }
                if ($requestedDelivery !== '') {
                    $metaParts[] = '<strong>Delivery:</strong> ' . $e($requestedDelivery);
                }
                $metaLine = implode(' &nbsp;|&nbsp; ', $metaParts);

                /** @var list<array<string, mixed>> $items */
                $items = is_array($order['items'] ?? null) ? $order['items'] : [];
                $itemRows = '';
                foreach ($items as $item) {
                    $itemName = (string) ($item['product_name_snapshot'] ?? '');
                    $unitName = (string) ($item['unit_name_snapshot'] ?? '');
                    $qty = $this->formatQuantity((float) ($item['quantity'] ?? 0));
                    $unitPrice = (float) ($item['unit_price_snapshot'] ?? 0);
                    $lineTotal = (float) ($item['line_total'] ?? 0);

                    $itemRows .= <<<HTML
<tr>
    <td>{$e($itemName)}</td>
    <td>{$e($unitName)}</td>
    <td class="num">{$e($qty)}</td>
    <td class="num">{$e($fmtMoney($unitPrice))}</td>
    <td class="num"><strong>{$e($fmtMoney($lineTotal))}</strong></td>
</tr>
HTML;
                }

                if ($itemRows === '') {
                    $itemRows = '<tr><td colspan="5" class="muted">No line items recorded.</td></tr>';
                }

                $ordersHtml .= <<<HTML
<div class="order-block">
    <table class="order-head">
        <tr>
            <td>
                <span class="order-num">{$e($orderNumber)}</span>
                <span class="badge {$badgeClass}">{$e($statusLabel)}</span>
                <div class="order-meta">{$metaLine}</div>
            </td>
            <td class="order-total-cell">
                <div class="order-total-label">Order Total</div>
                <div class="order-total-val">{$e($fmtMoney($orderTotal))}</div>
            </td>
        </tr>
    </table>
    <table class="items-table">
        <thead>
            <tr>
                <th>Product</th>
                <th style="width: 70px;">Unit</th>
                <th class="num" style="width: 60px;">Qty</th>
                <th class="num" style="width: 85px;">Unit Price</th>
                <th class="num" style="width: 95px;">Line Total</th>
            </tr>
        </thead>
        <tbody>
            {$itemRows}
        </tbody>
    </table>
</div>
HTML;
            }
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{$e($title)}</title>
<style>
    @page { margin: 16mm 14mm 16mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #1c1917; font-size: 9.5px; line-height: 1.4; margin: 0; }
    .header { border-bottom: 2px solid #047857; padding-bottom: 8px; margin-bottom: 12px; }
    .header-table { width: 100%; border-collapse: collapse; }
    .header-table td { vertical-align: top; }
    .brand { font-size: 14px; font-weight: bold; color: #047857; }
    .doc-title { font-size: 12px; font-weight: bold; color: #1c1917; margin-top: 2px; }
    .meta-right { text-align: right; font-size: 8.5px; color: #57534e; }
    .info-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; border: 1px solid #d6d3d1; background: #fafaf9; }
    .info-table td { padding: 8px 10px; vertical-align: top; font-size: 9px; }
    .section-label { font-size: 8px; text-transform: uppercase; font-weight: bold; color: #047857; letter-spacing: 0.4px; margin-bottom: 3px; }
    .kpi-table { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 14px -6px; }
    .kpi-card { border: 1px solid #e7e5e4; background: #ffffff; padding: 7px 9px; border-radius: 3px; }
    .kpi-label { font-size: 7.5px; text-transform: uppercase; color: #57534e; font-weight: bold; }
    .kpi-val { font-size: 12px; font-weight: bold; color: #1c1917; margin-top: 2px; }
    .kpi-val-emerald { color: #047857; }
    .kpi-sub { font-size: 8px; color: #78716c; margin-top: 1px; }
    .order-block { margin-bottom: 12px; border: 1px solid #d6d3d1; page-break-inside: avoid; }
    .order-head { width: 100%; border-collapse: collapse; background: #f5f5f4; border-bottom: 1px solid #d6d3d1; }
    .order-head td { padding: 6px 9px; vertical-align: middle; }
    .order-num { font-size: 10px; font-weight: bold; color: #1c1917; margin-right: 6px; }
    .order-meta { font-size: 8px; color: #57534e; margin-top: 3px; }
    .order-total-cell { text-align: right; width: 120px; }
    .order-total-label { font-size: 7.5px; text-transform: uppercase; color: #57534e; }
    .order-total-val { font-size: 11px; font-weight: bold; color: #047857; }
    .badge { display: inline-block; padding: 2px 6px; border-radius: 8px; font-size: 7.5px; font-weight: bold; text-transform: uppercase; }
    .badge-delivered { background: #d1fae5; color: #065f46; }
    .badge-declined { background: #fee2e2; color: #991b1b; }
    .badge-cancelled { background: #f5f5f4; color: #57534e; border: 1px solid #d6d3d1; }
    .badge-shipping { background: #e0e7ff; color: #3730a3; }
    .badge-progress { background: #dbeafe; color: #1e40af; }
    .badge-received { background: #fef3c7; color: #92400e; }
    .badge-pending { background: #e7e5e4; color: #44403c; }
    .items-table { width: 100%; border-collapse: collapse; }
    .items-table th { background: #fafaf9; color: #57534e; font-size: 8px; text-transform: uppercase; padding: 5px 8px; border-bottom: 1px solid #e7e5e4; text-align: left; }
    .items-table td { padding: 5px 8px; border-bottom: 1px solid #f5f5f4; font-size: 8.8px; }
    .items-table .num { text-align: right; }
    .muted { color: #78716c; text-align: center; padding: 10px; }
    .empty-box { border: 1px dashed #d6d3d1; background: #fafaf9; padding: 18px; text-align: center; color: #57534e; }
    .footer { margin-top: 14px; border-top: 1px solid #e7e5e4; padding-top: 6px; font-size: 8px; color: #78716c; text-align: center; }
</style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="brand">{$e($this->appName)}</div>
                    <div class="doc-title">{$e($title)}</div>
                </td>
                <td class="meta-right">
                    <div><strong>Printed:</strong> {$e($generatedAt)}</div>
                    <div><strong>Total Orders:</strong> {$e((string) count($orders))}</div>
                </td>
            </tr>
        </table>
    </div>

    {$buyerCardHtml}

    <table class="kpi-table">
        <tr>
            <td style="width: 25%;">
                <div class="kpi-card">
                    <div class="kpi-label">Active Revenue</div>
                    <div class="kpi-val kpi-val-emerald">{$e($fmtMoney($activeRevenue))}</div>
                    <div class="kpi-sub">{$e((string) $activeCount)} active orders</div>
                </div>
            </td>
            <td style="width: 25%;">
                <div class="kpi-card">
                    <div class="kpi-label">Delivered</div>
                    <div class="kpi-val">{$e($fmtMoney($deliveredRevenue))}</div>
                    <div class="kpi-sub">{$e((string) $deliveredCount)} delivered</div>
                </div>
            </td>
            <td style="width: 25%;">
                <div class="kpi-card">
                    <div class="kpi-label">Open Pipeline</div>
                    <div class="kpi-val">{$e($fmtMoney($openRevenue))}</div>
                    <div class="kpi-sub">{$e((string) $openCount)} open orders</div>
                </div>
            </td>
            <td style="width: 25%;">
                <div class="kpi-card">
                    <div class="kpi-label">Declined / Cancelled</div>
                    <div class="kpi-val">{$e($fmtMoney($excludedTotal))}</div>
                    <div class="kpi-sub">{$e((string) $excludedCount)} excluded</div>
                </div>
            </td>
        </tr>
    </table>

    {$ordersHtml}

    <div class="footer">
        {$e($this->appName)} &middot; {$e($title)} &middot; Active Revenue excludes declined &amp; cancelled orders
    </div>
</body>
</html>
HTML;
    }

    /**
     * Renders a consolidated blind warehouse Picking List PDF grouped by Category using Dompdf.
     *
     * @param list<array{
     *   category_name: string,
     *   product_name: string,
     *   unit_name: string,
     *   total_quantity: float,
     *   order_count: int,
     *   order_numbers: string
     * }> $pickItems
     * @param array<string, mixed> $meta
     */
    public function generatePickingListPdf(array $pickItems, array $meta = []): string
    {
        $html = $this->renderPickingListHtml($pickItems, $meta);

        return $this->renderHtmlToPdf($html);
    }

    /**
     * Builds self-contained HTML for a consolidated blind warehouse Picking List grouped by Category.
     *
     * @param list<array{
     *   category_name: string,
     *   product_name: string,
     *   unit_name: string,
     *   total_quantity: float,
     *   order_count: int,
     *   order_numbers: string
     * }> $pickItems
     * @param array<string, mixed> $meta
     */
    public function renderPickingListHtml(array $pickItems, array $meta = []): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $title = (string) ($meta['title'] ?? 'Consolidated Warehouse Picking List');
        $scopeLabel = (string) ($meta['scope_label'] ?? 'Open Fulfillment Orders');
        $generatedAt = (string) ($meta['generated_at'] ?? $this->defaultGeneratedAt());
        $orderCount = (int) ($meta['order_count'] ?? 0);
        $dateFrom = (string) ($meta['date_from'] ?? '');
        $dateTo = (string) ($meta['date_to'] ?? '');
        $deliveryScheduleLabel = (string) ($meta['delivery_schedule_label'] ?? '');

        $periodText = 'All Dates';
        if ($dateFrom !== '' && $dateTo !== '') {
            $periodText = "{$dateFrom} to {$dateTo}";
        } elseif ($dateFrom !== '') {
            $periodText = "From {$dateFrom}";
        } elseif ($dateTo !== '') {
            $periodText = "Up to {$dateTo}";
        }

        /** @var array<string, list<array{category_name: string, product_name: string, unit_name: string, total_quantity: float, order_count: int, order_numbers: string}>> $grouped */
        $grouped = [];
        foreach ($pickItems as $item) {
            $cat = trim((string) ($item['category_name'] ?? 'Other'));
            if ($cat === '') {
                $cat = 'Other';
            }
            $grouped[$cat][] = $item;
        }

        $sectionsHtml = '';
        if ($grouped === []) {
            $sectionsHtml = '<div class="empty-box">No items to pick for the selected orders and filters.</div>';
        } else {
            foreach ($grouped as $categoryName => $items) {
                $rowsHtml = '';
                foreach ($items as $item) {
                    $qtyFormatted = $this->formatQuantity((float) $item['total_quantity']);
                    $unitName = trim($item['unit_name']);
                    $qtyDisplay = $unitName !== '' ? "{$qtyFormatted} {$unitName}" : $qtyFormatted;
                    $cnt = (int) $item['order_count'];
                    $cntLabel = $cnt === 1 ? '1 order' : "{$cnt} orders";
                    $orderNums = trim($item['order_numbers']);

                    $rowsHtml .= <<<HTML
<tr>
    <td class="chk-cell"><span class="pick-box"></span></td>
    <td class="item-name">{$e($item['product_name'])}</td>
    <td class="qty-cell">{$e($qtyDisplay)}</td>
    <td class="cnt-cell">{$e($cntLabel)}</td>
    <td class="refs-cell">{$e($orderNums)}</td>
</tr>
HTML;
                }

                $catCount = count($items);
                $catCountLabel = $catCount === 1 ? '1 item' : "{$catCount} items";

                $sectionsHtml .= <<<HTML
<div class="cat-section">
    <div class="cat-header">
        <span>{$e($categoryName)}</span>
        <span class="cat-count">{$e($catCountLabel)}</span>
    </div>
    <table class="items-table">
        <thead>
            <tr>
                <th class="chk-col">Picked</th>
                <th>Product</th>
                <th class="qty-col">Total to Pick</th>
                <th class="cnt-col">Orders</th>
                <th class="refs-col">Order References</th>
            </tr>
        </thead>
        <tbody>
            {$rowsHtml}
        </tbody>
    </table>
</div>
HTML;
            }
        }

        $deliveryRow = $deliveryScheduleLabel !== ''
            ? '<div><strong>Delivery Window:</strong> ' . $e($deliveryScheduleLabel) . '</div>'
            : '';

        $distinctItemsCount = count($pickItems);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{$e($title)}</title>
<style>
    @page { margin: 16mm 14mm 16mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #1c1917; font-size: 9.5px; line-height: 1.4; margin: 0; }
    .header { border-bottom: 2px solid #047857; padding-bottom: 8px; margin-bottom: 12px; }
    .header-table { width: 100%; border-collapse: collapse; }
    .header-table td { vertical-align: top; }
    .brand { font-size: 14px; font-weight: bold; color: #047857; }
    .doc-title { font-size: 12.5px; font-weight: bold; color: #1c1917; margin-top: 2px; text-transform: uppercase; letter-spacing: 0.4px; }
    .meta-right { text-align: right; font-size: 8.5px; color: #57534e; }
    .info-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; border: 1px solid #d6d3d1; background: #fafaf9; }
    .info-table td { padding: 7px 10px; vertical-align: top; font-size: 9px; }
    .cat-section { margin-bottom: 13px; page-break-inside: avoid; }
    .cat-header { background: #047857; color: #ffffff; padding: 5px 9px; font-size: 9.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; }
    .cat-count { float: right; font-weight: normal; font-size: 8.5px; opacity: 0.9; }
    .items-table { width: 100%; border-collapse: collapse; border: 1px solid #d6d3d1; border-top: none; }
    .items-table th { background: #f5f5f4; color: #44403c; font-size: 8px; text-transform: uppercase; padding: 6px 7px; border-bottom: 1px solid #d6d3d1; text-align: left; }
    .items-table td { padding: 7px; border-bottom: 1px solid #e7e5e4; font-size: 9.2px; vertical-align: middle; }
    .items-table th.chk-col, .items-table td.chk-cell { width: 40px; text-align: center; }
    .items-table th.qty-col, .items-table td.qty-cell { width: 115px; text-align: right; font-weight: bold; color: #1c1917; }
    .items-table th.cnt-col, .items-table td.cnt-cell { width: 68px; text-align: center; color: #57534e; font-size: 8.5px; }
    .items-table th.refs-col, .items-table td.refs-cell { width: 150px; color: #57534e; font-size: 8px; }
    .item-name { font-weight: 600; color: #1c1917; }
    .pick-box { display: inline-block; width: 12px; height: 12px; border: 1.5px solid #44403c; border-radius: 2px; background: #ffffff; }
    .empty-box { border: 1px dashed #d6d3d1; background: #fafaf9; padding: 18px; text-align: center; color: #57534e; }
    .signoff-table { width: 100%; border-collapse: collapse; margin-top: 18px; }
    .signoff-table td { width: 50%; padding: 8px 12px 4px 0; vertical-align: bottom; font-size: 8.5px; color: #57534e; }
    .sig-line { border-bottom: 1px solid #a8a29e; height: 20px; margin-bottom: 4px; }
    .footer { margin-top: 16px; border-top: 1px solid #e7e5e4; padding-top: 6px; font-size: 8px; color: #78716c; text-align: center; }
</style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="brand">{$e($this->appName)}</div>
                    <div class="doc-title">{$e($title)}</div>
                </td>
                <td class="meta-right">
                    <div><strong>Printed:</strong> {$e($generatedAt)}</div>
                    <div><strong>Orders Covered:</strong> {$e((string) $orderCount)} &middot; <strong>Unique Items:</strong> {$e((string) $distinctItemsCount)}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="info-table">
        <tr>
            <td style="width: 55%;">
                <div><strong>Scope:</strong> {$e($scopeLabel)}</div>
                <div><strong>Order Period:</strong> {$e($periodText)}</div>
                {$deliveryRow}
            </td>
            <td style="width: 45%;">
                <div><strong>Warehouse Copy:</strong> Blind Pick Sheet (No Prices)</div>
                <div><strong>Categories:</strong> {$e((string) count($grouped))}</div>
            </td>
        </tr>
    </table>

    {$sectionsHtml}

    <table class="signoff-table">
        <tr>
            <td>
                <div class="sig-line"></div>
                <strong>Picked By</strong> &amp; Date / Time
            </td>
            <td>
                <div class="sig-line"></div>
                <strong>Verified By</strong> &amp; Signature
            </td>
        </tr>
    </table>

    <div class="footer">
        {$e($this->appName)} &middot; Consolidated Warehouse Picking List (No Prices)
    </div>
</body>
</html>
HTML;
    }

    private function renderHtmlToPdf(string $html): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function defaultGeneratedAt(): string
    {
        $resolvedTz = Timezone::resolve($this->timezone);

        return (new DateTimeImmutable('now', new DateTimeZone($resolvedTz)))->format('Y-m-d H:i')
            . ' ' . Timezone::label($resolvedTz);
    }

    private function formatQuantity(float $qty): string
    {
        $formatted = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');

        return ($formatted === '' || $formatted === '-0') ? '0' : $formatted;
    }
}
