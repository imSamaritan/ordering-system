<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SupplierSetupTokenRepository;
use App\Repositories\UserRepository;
use App\Support\Validator;
use DateTimeImmutable;
use Dibi\UniqueConstraintViolationException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use Throwable;

final class AuthService
{
    public const JWT_ALGORITHM = 'HS256';
    public const MIN_SETUP_SECRET_LENGTH = 32;
    public const SUPPLIER_INVITE_TTL_MINUTES = 60;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly VerificationService $verificationService,
        private readonly string $jwtSecret,
        private readonly int $jwtTtl,
        private readonly string $cookieName,
        private readonly bool $appDebug = false,
        private readonly ?SupplierSetupTokenRepository $supplierSetupTokenRepository = null
    ) {
    }

    public function getCookieName(): string
    {
        return $this->cookieName;
    }

    /**
     * Supplier setup is only available while no verified supplier exists,
     * no setup token has ever been marked as used, and the app has a strong JWT_SECRET.
     */
    public function isSupplierSetupAvailable(): bool
    {
        if ($this->supplierSetupTokenRepository === null) {
            return false;
        }

        if (strlen($this->jwtSecret) < self::MIN_SETUP_SECRET_LENGTH) {
            return false;
        }

        if ($this->userRepository->hasVerifiedSupplier()) {
            return false;
        }

        return !$this->supplierSetupTokenRepository->hasUsedToken();
    }

    /**
     * Authorizes the deployer using the existing JWT_SECRET from .env and issues a
     * 1-hour database-backed one-time supplier invite token (storing only its SHA-256 hash).
     *
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   invite_token?: string,
     *   redirect_url?: string,
     *   expires_at?: string
     * }
     */
    public function issueSupplierInviteToken(string $providedSecret): array
    {
        if (!$this->isSupplierSetupAvailable() || $this->supplierSetupTokenRepository === null) {
            return [
                'ok' => false,
                'status' => 403,
                'message' => 'Supplier setup is permanently locked because a supplier has already been registered.',
            ];
        }

        $trimmedSecret = trim($providedSecret);
        if ($trimmedSecret === '' || !hash_equals($this->jwtSecret, $trimmedSecret)) {
            return [
                'ok' => false,
                'status' => 403,
                'message' => 'Invalid application secret.',
                'errors' => ['setup_secret' => 'The provided application secret does not match.'],
            ];
        }

        $rawToken = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = (new DateTimeImmutable('+' . self::SUPPLIER_INVITE_TTL_MINUTES . ' minutes'))->format('Y-m-d H:i:s');

        $this->supplierSetupTokenRepository->createToken($tokenHash, $expiresAt);

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Supplier setup invite created. Redirecting to registration...',
            'invite_token' => $rawToken,
            'redirect_url' => '/register?supplier_invite=' . urlencode($rawToken),
            'expires_at' => $expiresAt,
        ];
    }

    public function isValidSupplierInviteToken(string $rawToken): bool
    {
        if (!$this->isSupplierSetupAvailable() || $this->supplierSetupTokenRepository === null) {
            return false;
        }

        $trimmed = trim($rawToken);
        if ($trimmed === '' || strlen($trimmed) < 32) {
            return false;
        }

        return $this->supplierSetupTokenRepository->findActiveByHash(hash('sha256', $trimmed)) !== null;
    }

    public function hasPendingUnverifiedSupplier(): bool
    {
        $supplier = $this->userRepository->findSupplier();

        return $supplier !== null && ($supplier['email_verified_at'] ?? null) === null;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   user?: array<string, mixed>,
     *   email_sent?: bool,
     *   debug_verify_url?: string
     * }
     */
    public function register(array $input): array
    {
        $role = strtolower(trim((string) ($input['role'] ?? 'customer')));
        $isSupplierRegistration = $role === 'supplier';

        if ($isSupplierRegistration) {
            if (
                $this->userRepository->hasVerifiedSupplier()
                || ($this->supplierSetupTokenRepository !== null && $this->supplierSetupTokenRepository->hasUsedToken())
            ) {
                return [
                    'ok' => false,
                    'status' => 403,
                    'message' => 'A supplier account is already registered. Additional supplier registrations are permanently blocked.',
                    'errors' => ['role' => 'Supplier registration is permanently closed.'],
                ];
            }

            $providedToken = trim((string) ($input['supplier_setup_token'] ?? ''));
            if (!$this->isValidSupplierInviteToken($providedToken)) {
                return [
                    'ok' => false,
                    'status' => 403,
                    'message' => 'Invalid or expired supplier setup invite token.',
                    'errors' => ['supplier_setup_token' => 'Your supplier invite link is invalid or has expired.'],
                ];
            }
        }

        $errors = Validator::validateRegistration($input, $isSupplierRegistration);
        if ($errors !== []) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please correct the highlighted fields.',
                'errors' => $errors,
            ];
        }

        $email = strtolower(trim((string) $input['email']));
        $existingUser = $this->userRepository->findByEmail($email);
        if ($existingUser !== null) {
            $isReplacingOwnUnverifiedSupplier = $isSupplierRegistration
                && ($existingUser['role'] ?? '') === 'supplier'
                && ($existingUser['email_verified_at'] ?? null) === null;

            if (!$isReplacingOwnUnverifiedSupplier) {
                return [
                    'ok' => false,
                    'status' => 409,
                    'message' => 'An account with this email address already exists.',
                    'errors' => ['email' => 'This email address is already registered.'],
                ];
            }
        }

        $companyName = trim((string) ($input['company_name'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $location = trim((string) ($input['location'] ?? ''));

        $payload = [
            'role' => $role,
            'company_name' => $companyName !== '' ? $companyName : null,
            'contact_name' => trim((string) $input['contact_name']),
            'email' => $email,
            'phone' => $phone !== '' ? $phone : null,
            'location' => $location !== '' ? $location : null,
            'password_hash' => password_hash((string) $input['password'], PASSWORD_DEFAULT),
        ];

        try {
            if ($isSupplierRegistration) {
                $userId = $this->userRepository->createOrReplaceUnverifiedSupplier($payload);
                if ($userId === null) {
                    return [
                        'ok' => false,
                        'status' => 403,
                        'message' => 'A supplier account is already registered. Additional supplier registrations are permanently blocked.',
                        'errors' => ['role' => 'Supplier registration is permanently closed.'],
                    ];
                }
            } else {
                $userId = $this->userRepository->create($payload);
            }
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), 'uq_users_single_supplier')) {
                return [
                    'ok' => false,
                    'status' => 403,
                    'message' => 'A supplier account is already registered. Additional supplier registrations are permanently blocked.',
                    'errors' => ['role' => 'Supplier registration is permanently closed.'],
                ];
            }

            return [
                'ok' => false,
                'status' => 409,
                'message' => 'An account with this email address already exists.',
                'errors' => ['email' => 'This email address is already registered.'],
            ];
        }

        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw new RuntimeException('Failed to load newly created user.');
        }

        $verification = $this->verificationService->createAndSendForUser($user);

        $message = $verification['email_sent']
            ? 'Account created. Please check your email to verify your address before signing in.'
            : 'Account created, but we could not send the verification email right now. Please try resending the verification link shortly or contact support.';

        $result = [
            'ok' => true,
            'status' => 201,
            'message' => $message,
            'user' => UserRepository::toPublicArray($user),
            'email_sent' => $verification['email_sent'],
        ];

        if ($this->appDebug) {
            $result['debug_verify_url'] = $verification['verify_url'];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   code?: string,
     *   errors?: array<string, string>,
     *   user?: array<string, mixed>,
     *   token?: string
     * }
     */
    public function login(array $input): array
    {
        $errors = Validator::validateLogin($input);
        if ($errors !== []) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please enter a valid email address and password.',
                'errors' => $errors,
            ];
        }

        $email = strtolower(trim((string) $input['email']));
        $password = (string) $input['password'];
        $user = $this->userRepository->findByEmail($email);

        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            return [
                'ok' => false,
                'status' => 401,
                'message' => 'Invalid email address or password.',
            ];
        }

        if ((int) ($user['is_active'] ?? 0) !== 1) {
            return [
                'ok' => false,
                'status' => 403,
                'message' => 'This account has been deactivated. Please contact support.',
            ];
        }

        if ($user['email_verified_at'] === null) {
            return [
                'ok' => false,
                'status' => 403,
                'code' => 'EMAIL_NOT_VERIFIED',
                'message' => 'Please verify your email address before signing in.',
            ];
        }

        $publicUser = UserRepository::toPublicArray($user);
        $token = $this->issueToken($publicUser);

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Signed in successfully.',
            'user' => $publicUser,
            'token' => $token,
        ];
    }

    /**
     * @return array{ok: bool, status: int, message: string, email_sent?: bool, debug_verify_url?: string}
     */
    public function resendVerification(string $email): array
    {
        if (!Validator::isValidEmail($email)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please provide a valid email address.',
            ];
        }

        $user = $this->userRepository->findByEmail($email);
        if ($user === null) {
            return [
                'ok' => true,
                'status' => 200,
                'message' => 'If an unverified account exists for this email, a new verification link has been sent.',
            ];
        }

        if ($user['email_verified_at'] !== null) {
            return [
                'ok' => false,
                'status' => 400,
                'message' => 'This email address is already verified. You can sign in now.',
            ];
        }

        $verification = $this->verificationService->createAndSendForUser($user);

        if (!$verification['email_sent']) {
            return [
                'ok' => false,
                'status' => 503,
                'message' => 'We could not send the verification email right now. Please try again in a moment.',
                'email_sent' => false,
            ];
        }

        $result = [
            'ok' => true,
            'status' => 200,
            'message' => 'A fresh verification email has been sent. Please check your inbox.',
            'email_sent' => true,
        ];

        if ($this->appDebug) {
            $result['debug_verify_url'] = $verification['verify_url'];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $publicUser
     */
    public function issueToken(array $publicUser): string
    {
        if (strlen($this->jwtSecret) < 16) {
            throw new RuntimeException('JWT_SECRET must be configured with at least 16 characters.');
        }

        $now = time();
        $payload = [
            'sub' => (int) $publicUser['id'],
            'role' => (string) $publicUser['role'],
            'email' => (string) $publicUser['email'],
            'iat' => $now,
            'exp' => $now + $this->jwtTtl,
        ];

        return JWT::encode($payload, $this->jwtSecret, self::JWT_ALGORITHM);
    }

    /**
     * @return array{sub: int, role: string, email: string, iat: int, exp: int}|null
     */
    public function decodeToken(string $jwt): ?array
    {
        if ($jwt === '' || strlen($this->jwtSecret) < 16) {
            return null;
        }

        try {
            $decoded = (array) JWT::decode($jwt, new Key($this->jwtSecret, self::JWT_ALGORITHM));
            if (!isset($decoded['sub'], $decoded['role'], $decoded['email'])) {
                return null;
            }

            return [
                'sub' => (int) $decoded['sub'],
                'role' => (string) $decoded['role'],
                'email' => (string) $decoded['email'],
                'iat' => (int) ($decoded['iat'] ?? 0),
                'exp' => (int) ($decoded['exp'] ?? 0),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Resolve the currently authenticated public user array from request cookies, or null when anonymous/invalid.
     *
     * @param array<string, mixed> $cookies
     * @return array<string, mixed>|null
     */
    public function resolveAuthenticatedUser(array $cookies): ?array
    {
        $token = (string) ($cookies[$this->cookieName] ?? '');
        $claims = $this->decodeToken($token);
        if ($claims === null) {
            return null;
        }

        $user = $this->userRepository->findById($claims['sub']);
        if ($user === null || (int) ($user['is_active'] ?? 0) !== 1 || $user['email_verified_at'] === null) {
            return null;
        }

        return UserRepository::toPublicArray($user);
    }

    public function buildAuthCookieHeader(string $jwt, bool $isSecure): string
    {
        $parts = [
            "{$this->cookieName}=" . rawurlencode($jwt),
            'Path=/',
            "Max-Age={$this->jwtTtl}",
            'HttpOnly',
            'SameSite=Lax',
        ];

        if ($isSecure) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }

    public function buildClearCookieHeader(bool $isSecure): string
    {
        $parts = [
            "{$this->cookieName}=",
            'Path=/',
            'Max-Age=0',
            'Expires=Thu, 01 Jan 1970 00:00:00 GMT',
            'HttpOnly',
            'SameSite=Lax',
        ];

        if ($isSecure) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }
}
