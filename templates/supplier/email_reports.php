<?php
/**
 * @var string $basePath
 * @var string|null $initialEmailStatus
 */
$allowedStatuses = ['all', 'sent', 'failed'];
$emailReportsInitialStatus = in_array($initialEmailStatus ?? 'all', $allowedStatuses, true)
    ? (string) ($initialEmailStatus ?? 'all')
    : 'all';
$emailReportsAutoLoad = true;
$emailReportsSyncUrl = true;
$supplierNavMode = 'email_reports';
$supplierSubtitle = 'Review read-only email delivery status reports for order alerts, cancellations, and account security notifications.';
?>
<div x-data="supplierEmailReportsPage" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-5 sm:space-y-6">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <?php require dirname(__DIR__) . '/partials/email_reports.php'; ?>
</div>
