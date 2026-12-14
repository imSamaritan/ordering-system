import { apiRequest, getBasePath } from '../shared/api.js';
import type { User } from '../types/index.js';

interface LoginResponse {
  message: string;
  user: User;
}

interface RegisterResponse {
  message: string;
  user: User;
  email_sent: boolean;
  debug_verify_url?: string;
}

interface ResendResponse {
  message: string;
  email_sent?: boolean;
  debug_verify_url?: string;
}

interface ForgotPasswordResponse {
  message: string;
  debug_reset_url?: string;
}

interface ResetPasswordResponse {
  message: string;
}

interface SupplierSetupTokenResponse {
  message: string;
  redirect_url?: string;
}

function emptyFieldErrors(): Record<string, string> {
  return {};
}

function registerAuthComponents(): void {
  const Alpine = window.Alpine;
  if (!Alpine) return;

  Alpine.data('loginForm', () => ({
    email: '',
    password: '',
    submitting: false,
    error: '',
    fieldErrors: emptyFieldErrors(),
    showResend: false,
    resending: false,
    resendMessage: '',
    debugVerifyUrl: '',

    async submit(): Promise<void> {
      this.submitting = true;
      this.error = '';
      this.fieldErrors = {};
      this.showResend = false;
      this.resendMessage = '';
      this.debugVerifyUrl = '';

      try {
        const res = await apiRequest<LoginResponse>('/auth/login', {
          method: 'POST',
          body: JSON.stringify({
            email: this.email,
            password: this.password,
          }),
        });

        if (!res.success || !res.data) {
          this.error = res.message ?? 'Unable to sign in.';
          this.fieldErrors = res.errors ?? {};
          if (res.errors?.code === 'EMAIL_NOT_VERIFIED') {
            this.showResend = true;
          }
          return;
        }

        const authStore = Alpine.store('auth');
        authStore.user = res.data.user;
        const toast = Alpine.store('toast');
        toast.push('Welcome back, ' + res.data.user.contact_name + '!', 'success');

        const base = getBasePath();
        if (res.data.user.role === 'supplier') {
          window.location.href = `${base}/supplier`;
        } else {
          window.location.href = `${base}/`;
        }
      } catch {
        this.error = 'Network error. Please try again.';
      } finally {
        this.submitting = false;
      }
    },

    async resend(): Promise<void> {
      if (!this.email) return;
      this.resending = true;
      this.resendMessage = '';
      this.debugVerifyUrl = '';
      try {
        const res = await apiRequest<ResendResponse>('/auth/resend-verification', {
          method: 'POST',
          body: JSON.stringify({ email: this.email }),
        });
        if (res.success && res.data) {
          this.resendMessage = res.data.message;
          if (res.data.debug_verify_url) {
            this.debugVerifyUrl = res.data.debug_verify_url;
          }
        } else {
          this.error = res.message ?? 'Could not resend verification email.';
        }
      } catch {
        this.error = 'Network error while resending verification email.';
      } finally {
        this.resending = false;
      }
    },
  }));

  Alpine.data('supplierSetupForm', () => ({
    setup_secret: '',
    submitting: false,
    error: '',
    fieldErrors: emptyFieldErrors(),

    async submit(): Promise<void> {
      this.error = '';
      this.fieldErrors = {};
      this.submitting = true;

      try {
        const res = await apiRequest<SupplierSetupTokenResponse>('/auth/supplier-setup-token', {
          method: 'POST',
          body: JSON.stringify({
            setup_secret: this.setup_secret,
          }),
        });

        if (!res.success || !res.data?.redirect_url) {
          this.error = res.message ?? 'Unable to authorize supplier setup.';
          this.fieldErrors = res.errors ?? {};
          return;
        }

        const base = getBasePath();
        window.location.href = `${base}${res.data.redirect_url}`;
      } catch {
        this.error = 'Network error. Please try again.';
      } finally {
        this.submitting = false;
      }
    },
  }));

  Alpine.data('registerForm', (open: unknown = false, token: unknown = '') => {
    const isSupplierOpen = Boolean(open);
    const inviteToken = typeof token === 'string' ? token : '';

    return {
      supplierRegistrationOpen: isSupplierOpen,
      supplier_setup_token: inviteToken,
      role: isSupplierOpen ? 'supplier' : 'customer',
      company_name: '',
      contact_name: '',
      email: '',
      confirm_email: '',
      phone: '',
      location: '',
      password: '',
      confirm_password: '',
      submitting: false,
      error: '',
      fieldErrors: emptyFieldErrors(),
      successMessage: '',
      debugVerifyUrl: '',

      async submit(): Promise<void> {
        this.error = '';
        this.fieldErrors = {};
        this.successMessage = '';
        this.debugVerifyUrl = '';

        if (
          this.role === 'supplier' &&
          this.email.trim().toLowerCase() !== this.confirm_email.trim().toLowerCase()
        ) {
          this.fieldErrors.confirm_email = 'Email addresses do not match.';
          return;
        }

        if (this.password !== this.confirm_password) {
          this.fieldErrors.confirm_password = 'Passwords do not match.';
          return;
        }

        this.submitting = true;
        try {
          const payload: Record<string, string> = {
            role: this.role,
            company_name:
              this.role === 'company' || this.role === 'supplier' ? this.company_name : '',
            contact_name: this.contact_name,
            email: this.email,
            phone: this.phone,
            location: this.location,
            password: this.password,
          };

          if (this.role === 'supplier') {
            payload.supplier_setup_token = this.supplier_setup_token;
          }

          const res = await apiRequest<RegisterResponse>('/auth/register', {
            method: 'POST',
            body: JSON.stringify(payload),
          });

          if (!res.success || !res.data) {
            this.error = res.message ?? 'Registration failed.';
            this.fieldErrors = res.errors ?? {};
            return;
          }

          this.successMessage = res.data.message;
          if (res.data.debug_verify_url) {
            this.debugVerifyUrl = res.data.debug_verify_url;
          }
          const toast = Alpine.store('toast');
          if (res.data.email_sent === false) {
            toast.push(
              'Account created, but the verification email could not be sent right now.',
              'error'
            );
          } else {
            toast.push('Account created! Please verify your email.', 'success');
          }
        } catch {
          this.error = 'Network error. Please try again.';
        } finally {
          this.submitting = false;
        }
      },
    };
  });

  Alpine.data('verifyResendForm', () => ({
    email: '',
    submitting: false,
    message: '',
    error: '',
    debugVerifyUrl: '',

    async submit(): Promise<void> {
      this.submitting = true;
      this.message = '';
      this.error = '';
      this.debugVerifyUrl = '';
      try {
        const res = await apiRequest<ResendResponse>('/auth/resend-verification', {
          method: 'POST',
          body: JSON.stringify({ email: this.email }),
        });
        if (res.success && res.data) {
          this.message = res.data.message;
          if (res.data.debug_verify_url) {
            this.debugVerifyUrl = res.data.debug_verify_url;
          }
        } else {
          this.error = res.message ?? 'Could not resend verification link.';
        }
      } catch {
        this.error = 'Network error. Please try again.';
      } finally {
        this.submitting = false;
      }
    },
  }));

  Alpine.data('forgotPasswordForm', () => ({
    email: '',
    submitting: false,
    error: '',
    successMessage: '',
    debugResetUrl: '',

    async submit(): Promise<void> {
      this.submitting = true;
      this.error = '';
      this.successMessage = '';
      this.debugResetUrl = '';

      try {
        const res = await apiRequest<ForgotPasswordResponse>('/auth/forgot-password', {
          method: 'POST',
          body: JSON.stringify({ email: this.email }),
        });

        if (res.success && res.data) {
          this.successMessage = res.data.message;
          if (res.data.debug_reset_url) {
            this.debugResetUrl = res.data.debug_reset_url;
          }
          const toast = Alpine.store('toast');
          toast.push('Reset instructions sent if the account exists.', 'success');
        } else {
          this.error = res.message ?? 'Unable to process your request right now.';
        }
      } catch {
        this.error = 'Network error. Please try again.';
      } finally {
        this.submitting = false;
      }
    },
  }));

  Alpine.data('resetPasswordForm', (token: unknown = '') => ({
    token: typeof token === 'string' ? token : '',
    password: '',
    confirm_password: '',
    submitting: false,
    error: '',
    fieldErrors: emptyFieldErrors(),
    successMessage: '',

    async submit(): Promise<void> {
      this.error = '';
      this.fieldErrors = {};

      if (this.password.length < 8) {
        this.fieldErrors.password = 'Password must be at least 8 characters long.';
        return;
      }

      if (this.password !== this.confirm_password) {
        this.fieldErrors.confirm_password = 'Passwords do not match.';
        return;
      }

      this.submitting = true;
      try {
        const res = await apiRequest<ResetPasswordResponse>('/auth/reset-password', {
          method: 'POST',
          body: JSON.stringify({
            token: this.token,
            password: this.password,
            confirm_password: this.confirm_password,
          }),
        });

        if (!res.success || !res.data) {
          this.error = res.message ?? 'Unable to reset your password.';
          this.fieldErrors = res.errors ?? {};
          return;
        }

        this.successMessage = res.data.message;
        this.password = '';
        this.confirm_password = '';
        const toast = Alpine.store('toast');
        toast.push('Password updated! You can now sign in.', 'success');
      } catch {
        this.error = 'Network error. Please try again.';
      } finally {
        this.submitting = false;
      }
    },
  }));
}

if (document.readyState === 'loading') {
  document.addEventListener('alpine:init', registerAuthComponents);
} else {
  registerAuthComponents();
}
