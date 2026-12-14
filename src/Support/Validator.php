<?php

declare(strict_types=1);

namespace App\Support;

final class Validator
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateRegistration(array $input, bool $allowSupplier = false): array
    {
        $errors = [];

        $role = strtolower(trim((string) ($input['role'] ?? 'customer')));
        $allowedRoles = $allowSupplier ? ['customer', 'company', 'supplier'] : ['customer', 'company'];
        if (!in_array($role, $allowedRoles, true)) {
            $errors['role'] = $allowSupplier
                ? 'Account type must be customer, company, or supplier.'
                : 'Account type must be customer or company.';
        }

        $contactName = trim((string) ($input['contact_name'] ?? ''));
        if ($contactName === '' || mb_strlen($contactName) < 2) {
            $errors['contact_name'] = 'Contact name must be at least 2 characters.';
        } elseif (mb_strlen($contactName) > 191) {
            $errors['contact_name'] = 'Contact name must not exceed 191 characters.';
        }

        $companyName = trim((string) ($input['company_name'] ?? ''));
        if (in_array($role, ['company', 'supplier'], true) && $companyName === '') {
            $errors['company_name'] = $role === 'supplier'
                ? 'Company name is required for supplier accounts.'
                : 'Company name is required for company accounts.';
        } elseif (mb_strlen($companyName) > 191) {
            $errors['company_name'] = 'Company name must not exceed 191 characters.';
        }

        $email = strtolower(trim((string) ($input['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'A valid email address is required.';
        } elseif (mb_strlen($email) > 191) {
            $errors['email'] = 'Email address must not exceed 191 characters.';
        }

        $password = (string) ($input['password'] ?? '');
        if (mb_strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters long.';
        } elseif (mb_strlen($password) > 128) {
            $errors['password'] = 'Password must not exceed 128 characters.';
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && mb_strlen($phone) > 50) {
            $errors['phone'] = 'Phone number must not exceed 50 characters.';
        }

        $location = trim((string) ($input['location'] ?? ''));
        if ($location !== '' && mb_strlen($location) > 255) {
            $errors['location'] = 'Location must not exceed 255 characters.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateLogin(array $input): array
    {
        $errors = [];

        $email = strtolower(trim((string) ($input['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'A valid email address is required.';
        }

        $password = (string) ($input['password'] ?? '');
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        return $errors;
    }

    public static function isValidEmail(string $email): bool
    {
        $trimmed = trim($email);
        return $trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validatePasswordReset(array $input): array
    {
        $errors = [];

        $token = trim((string) ($input['token'] ?? ''));
        if ($token === '') {
            $errors['token'] = 'A valid password reset token is required.';
        }

        $password = (string) ($input['password'] ?? '');
        if (mb_strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters long.';
        } elseif (mb_strlen($password) > 128) {
            $errors['password'] = 'Password must not exceed 128 characters.';
        }

        if (array_key_exists('confirm_password', $input) && (string) $input['confirm_password'] !== $password) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        return $errors;
    }

    /**
     * Validates profile update payload respecting account role rules.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateProfileUpdate(array $input, string $role): array
    {
        $errors = [];

        $contactName = trim((string) ($input['contact_name'] ?? ''));
        if ($contactName === '' || mb_strlen($contactName) < 2) {
            $errors['contact_name'] = 'Contact name must be at least 2 characters.';
        } elseif (mb_strlen($contactName) > 191) {
            $errors['contact_name'] = 'Contact name must not exceed 191 characters.';
        }

        $companyName = trim((string) ($input['company_name'] ?? ''));
        if ($role === 'company' && $companyName === '') {
            $errors['company_name'] = 'Company name is required for company accounts.';
        } elseif (mb_strlen($companyName) > 191) {
            $errors['company_name'] = 'Company name must not exceed 191 characters.';
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && mb_strlen($phone) > 50) {
            $errors['phone'] = 'Phone number must not exceed 50 characters.';
        }

        $location = trim((string) ($input['location'] ?? ''));
        if ($location !== '' && mb_strlen($location) > 255) {
            $errors['location'] = 'Location must not exceed 255 characters.';
        }

        return $errors;
    }

    /**
     * Validates authenticated password change request.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validatePasswordChange(array $input): array
    {
        $errors = [];

        $currentPassword = (string) ($input['current_password'] ?? '');
        if ($currentPassword === '') {
            $errors['current_password'] = 'Current password is required.';
        }

        $newPassword = (string) ($input['new_password'] ?? '');
        if (mb_strlen($newPassword) < 8) {
            $errors['new_password'] = 'New password must be at least 8 characters long.';
        } elseif (mb_strlen($newPassword) > 128) {
            $errors['new_password'] = 'New password must not exceed 128 characters.';
        } elseif ($currentPassword !== '' && $newPassword === $currentPassword) {
            $errors['new_password'] = 'New password must be different from your current password.';
        }

        $confirmPassword = (string) ($input['confirm_password'] ?? '');
        if ($confirmPassword === '') {
            $errors['confirm_password'] = 'Please confirm your new password.';
        } elseif ($confirmPassword !== $newPassword) {
            $errors['confirm_password'] = 'New passwords do not match.';
        }

        return $errors;
    }
}
