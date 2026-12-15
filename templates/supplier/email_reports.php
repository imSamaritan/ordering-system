<?php
/**
 * @var string $basePath
 * @var string|null $initialEmailStatus
 * @var string|null $initialEmailAudience
 */
$allowedStatuses = ['all', 'sent', 'failed'];
$emailReportsInitialStatus = in_array($initialEmailStatus ?? 'all', $allowedStatuses, true)
    ? (string) ($initialEmailStatus ?? 'all')
    : 'all';
$allowedAudiences = ['all', 'supplier', 'customer'];
$emailReportsInitialAudience = in_array($initialEmailAudience ?? 'all', $allowedAudiences, true)
    ? (string) ($initialEmailAudience ?? 'all')
    : 'all';
$emailReportsAutoLoad = true;
$emailReportsSyncUrl = true;
$supplierNavMode = 'email_reports';
$supplierSubtitle = 'Review email delivery status reports for incoming order alerts, outbound customer order notifications, and account security emails.';
?>
<div x-data="supplierEmailReportsPage" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-5 sm:space-y-6">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <?php require dirname(__DIR__) . '/partials/email_reports.php'; ?>
</div>
