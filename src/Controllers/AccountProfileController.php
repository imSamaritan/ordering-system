<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\EmailLogRepository;
use App\Repositories\UserRepository;
use App\Services\EmailService;
use App\Support\ResponseHelper;
use App\Support\Timezone;
use App\Support\Validator;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class AccountProfileController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EmailLogRepository $emailLogRepository,
        private readonly EmailService $emailService,
        private readonly string $appUrl,
        private readonly string $appName,
        private readonly string $timezone = Timezone::DEFAULT_TIMEZONE
    ) {
    }

    public function show(Request $request, Response $response): Response
    {
        $authUser = $this->resolveAuthUser($request);
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $userId = (int) $authUser['id'];
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            return ResponseHelper::error($response, 'Account not found.', 404);
        }

        $query = $request->getQueryParams();
        $page = isset($query['page']) && is_numeric($query['page']) ? max(1, (int) $query['page']) : 1;
        $perPage = isset($query['per_page']) && is_numeric($query['per_page'])
            ? max(1, min(50, (int) $query['per_page']))
            : 10;

        $logPage = $this->emailLogRepository->findPaginatedByUserId($userId, $page, $perPage);

        return ResponseHelper::json($response, [
            'user' => UserRepository::toPublicArray($user),
            'notifications' => $logPage['items'],
            'pagination' => $logPage['pagination'],
            'timezone_label' => Timezone::label($this->timezone),
        ]);
    }

    public function emailReports(Request $request, Response $response): Response
    {
        $authUser = $this->resolveAuthUser($request);
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $userId = (int) $authUser['id'];
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            return ResponseHelper::error($response, 'Account not found.', 404);
        }

        $query = $request->getQueryParams();
        $status = isset($query['status']) && trim((string) $query['status']) !== ''
            ? strtolower(trim((string) $query['status']))
            : 'all';

        if (!in_array($status, ['all', 'sent', 'failed'], true)) {
            return ResponseHelper::error($response, 'Invalid email status filter. Allowed: all, sent, failed.', 422, [
                'status' => 'Invalid email status filter. Allowed: all, sent, failed.',
            ]);
        }

        $search = isset($query['search']) ? trim((string) $query['search']) : '';
        $page = isset($query['page']) && is_numeric($query['page']) ? max(1, (int) $query['page']) : 1;
        $perPage = isset($query['per_page']) && is_numeric($query['per_page'])
            ? max(1, min(50, (int) $query['per_page']))
            : 10;

        $isSupplier = (string) ($user['role'] ?? '') === 'supplier';
        if ($isSupplier) {
            $audience = isset($query['audience']) && trim((string) $query['audience']) !== ''
                ? strtolower(trim((string) $query['audience']))
                : 'all';

            if (!in_array($audience, ['all', 'supplier', 'customer'], true)) {
                return ResponseHelper::error($response, 'Invalid audience filter. Allowed: all, supplier, customer.', 422, [
                    'audience' => 'Invalid audience filter. Allowed: all, supplier, customer.',
                ]);
            }

            $logPage = $this->emailLogRepository->findPaginatedForSupplier($userId, $page, $perPage, [
                'status' => $status,
                'audience' => $audience,
                'search' => $search !== '' ? $search : null,
            ]);
            $statusCounts = $this->emailLogRepository->getStatusCountsForSupplier(
                $userId,
                $audience,
                $search !== '' ? $search : null
            );
            $audienceCounts = $this->emailLogRepository->getAudienceCountsForSupplier(
                $userId,
                $search !== '' ? $search : null
            );

            return ResponseHelper::json($response, [
                'user' => UserRepository::toPublicArray($user),
                'notifications' => $logPage['items'],
                'status_counts' => $statusCounts,
                'audience' => $audience,
                'audience_counts' => $audienceCounts,
                'pagination' => $logPage['pagination'],
                'timezone_label' => Timezone::label($this->timezone),
            ]);
        }

        $logPage = $this->emailLogRepository->findPaginatedByUserId($userId, $page, $perPage, [
            'status' => $status,
            'search' => $search !== '' ? $search : null,
        ]);
        $statusCounts = $this->emailLogRepository->getStatusCountsByUserId(
            $userId,
            $search !== '' ? $search : null
        );

        return ResponseHelper::json($response, [
            'user' => UserRepository::toPublicArray($user),
            'notifications' => $logPage['items'],
            'status_counts' => $statusCounts,
            'pagination' => $logPage['pagination'],
            'timezone_label' => Timezone::label($this->timezone),
        ]);
    }

    public function updateProfile(Request $request, Response $response): Response
    {
        $authUser = $this->resolveAuthUser($request);
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $userId = (int) $authUser['id'];
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            return ResponseHelper::error($response, 'Account not found.', 404);
        }

        $body = $this->parseBody($request);
        $role = (string) $user['role'];
        $errors = Validator::validateProfileUpdate($body, $role);
        if ($errors !== []) {
            return ResponseHelper::error($response, 'Please correct the highlighted fields.', 422, $errors);
        }

        $companyName = trim((string) ($body['company_name'] ?? ''));
        $contactName = trim((string) ($body['contact_name'] ?? ''));
        $phone = trim((string) ($body['phone'] ?? ''));
        $location = trim((string) ($body['location'] ?? ''));

        $this->userRepository->updateProfile($userId, [
            'company_name' => $companyName !== '' ? $companyName : null,
            'contact_name' => $contactName,
            'phone' => $phone !== '' ? $phone : null,
            'location' => $location !== '' ? $location : null,
        ]);

        $updated = $this->userRepository->findById($userId);
        if ($updated === null) {
            return ResponseHelper::error($response, 'Account not found.', 404);
        }

        return ResponseHelper::json($response, [
            'message' => 'Profile details updated successfully.',
            'user' => UserRepository::toPublicArray($updated),
        ]);
    }

    public function changePassword(Request $request, Response $response): Response
    {
        $authUser = $this->resolveAuthUser($request);
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $userId = (int) $authUser['id'];
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            return ResponseHelper::error($response, 'Account not found.', 404);
        }

        $body = $this->parseBody($request);
        $errors = Validator::validatePasswordChange($body);
        if ($errors !== []) {
            return ResponseHelper::error($response, 'Please correct the highlighted fields.', 422, $errors);
        }

        $currentPassword = (string) ($body['current_password'] ?? '');
        if (!password_verify($currentPassword, (string) $user['password_hash'])) {
            return ResponseHelper::error($response, 'Current password is incorrect.', 422, [
                'current_password' => 'Current password is incorrect.',
            ]);
        }

        $newPassword = (string) ($body['new_password'] ?? '');
        $this->userRepository->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT));

        $emailResult = $this->sendPasswordChangedEmail($user);

        $message = $emailResult['sent']
            ? 'Password changed successfully. A security confirmation email has been sent.'
            : 'Password changed successfully, though we could not deliver the security confirmation email right now.';

        return ResponseHelper::json($response, [
            'message' => $message,
            'email_sent' => $emailResult['sent'],
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @return array{sent: bool, error: ?string}
     */
    private function sendPasswordChangedEmail(array $user): array
    {
        $userId = (int) $user['id'];
        $recipientEmail = (string) $user['email'];
        $recipientName = (string) ($user['contact_name'] ?? 'Valued User');
        $tzLabel = Timezone::label($this->timezone);
        $changedAt = date('Y-m-d H:i:s') . ' ' . $tzLabel;
        $forgotUrl = rtrim($this->appUrl, '/') . '/forgot-password';

        $escapedApp = htmlspecialchars($this->appName, ENT_QUOTES, 'UTF-8');
        $escapedName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
        $escapedEmail = htmlspecialchars($recipientEmail, ENT_QUOTES, 'UTF-8');
        $escapedTime = htmlspecialchars($changedAt, ENT_QUOTES, 'UTF-8');
        $escapedForgotUrl = htmlspecialchars($forgotUrl, ENT_QUOTES, 'UTF-8');

        $subject = 'Password updated for your ' . $this->appName . ' account';

        $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>{$subject}</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1c1917; background-color: #f5f5f4; padding: 24px;">
  <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e5e4; border-radius: 10px; overflow: hidden;">
    <div style="background: #065f46; color: #ffffff; padding: 20px 24px;">
      <h1 style="margin: 0; font-size: 18px;">{$escapedApp}</h1>
      <p style="margin: 4px 0 0; font-size: 13px; color: #d1fae5;">Account Security Notification</p>
    </div>
    <div style="padding: 24px; font-size: 14px; line-height: 1.6;">
      <p style="margin-top: 0;">Hello {$escapedName},</p>
      <p>This is a confirmation that the password for your account (<strong>{$escapedEmail}</strong>) was changed on <strong>{$escapedTime}</strong>.</p>
      <p>If you made this change, no further action is needed.</p>
      <p style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 14px; border-radius: 8px;">
        <strong>Didn't make this change?</strong> Reset your password immediately using our password recovery page:
        <br><a href="{$escapedForgotUrl}" style="color: #991b1b; font-weight: bold;">{$escapedForgotUrl}</a>
      </p>
      <p style="margin-bottom: 0; color: #78716c; font-size: 12px;">Regards,<br>{$escapedApp}</p>
    </div>
  </div>
</body>
</html>
HTML;

        $plainTextBody = "Hello {$recipientName},\n\n"
            . "This is a confirmation that the password for your account ({$recipientEmail}) was changed on {$changedAt}.\n\n"
            . "If you made this change, no further action is needed.\n"
            . "If you did NOT make this change, reset your password immediately at: {$forgotUrl}\n\n"
            . "Regards,\n{$this->appName}";

        return $this->emailService->send(
            $userId,
            $recipientEmail,
            $recipientName,
            'password_changed',
            $subject,
            $htmlBody,
            $plainTextBody,
            null
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveAuthUser(Request $request): ?array
    {
        $user = $request->getAttribute('auth_user');

        return is_array($user) && isset($user['id']) ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseBody(Request $request): array
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed) && $parsed !== []) {
            /** @var array<string, mixed> $parsed */
            return $parsed;
        }

        $raw = (string) $request->getBody();
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                /** @var array<string, mixed> $decoded */
                return $decoded;
            }
        }

        return [];
    }
}
