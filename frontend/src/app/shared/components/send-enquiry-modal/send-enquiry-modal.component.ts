import {
  ChangeDetectionStrategy,
  Component,
  HostListener,
  computed,
  inject,
  input,
  output,
  signal,
} from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../../core/auth/auth.service';
import { EnquiryApiService } from '../../../core/enquiry/enquiry-api.service';
import { NotificationService } from '../../../core/notifications/notification.service';

@Component({
  selector: 'app-send-enquiry-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule],
  templateUrl: './send-enquiry-modal.component.html',
  styleUrl: './send-enquiry-modal.component.scss',
})
export class SendEnquiryModalComponent {
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly enquiryApi = inject(EnquiryApiService);
  private readonly notifications = inject(NotificationService);
  private readonly router = inject(Router);

  readonly businessSlug = input.required<string>();
  readonly businessName = input.required<string>();
  readonly productId = input<number | null>(null);
  readonly productName = input<string | null>(null);

  readonly closed = output<void>();
  readonly submitted = output<{ id: number; enquiry_number: string }>();

  readonly submitting = signal(false);
  readonly submitError = signal('');
  readonly submittedResult = signal<{ id: number; enquiry_number: string } | null>(null);

  readonly currentUser = computed(() => this.auth.user());
  readonly isAuthenticated = computed(() => this.auth.isAuthenticated());

  readonly form = this.fb.nonNullable.group({
    full_name: ['', [Validators.maxLength(150)]],
    mobile: ['', [Validators.maxLength(25)]],
    email: ['', [Validators.email, Validators.maxLength(190)]],
    subject: ['', [Validators.maxLength(180)]],
    message: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(5000)]],
  });

  constructor() {
    const product = this.productName();
    if (product) {
      this.form.patchValue({ subject: `Enquiry about ${product}`.slice(0, 180) });
    }
    if (!this.isAuthenticated()) {
      try {
        const saved = globalThis.sessionStorage?.getItem('bbg_visitor_contact_v1');
        if (saved) {
          const parsed = JSON.parse(saved) as { full_name?: string; mobile?: string; email?: string };
          this.form.patchValue({
            full_name: parsed.full_name ?? '',
            mobile: parsed.mobile ?? '',
            email: parsed.email ?? '',
          });
        }
      } catch {
        // Ignore storage errors
      }
    }
  }

  @HostListener('document:keydown.escape')
  onEscape(): void {
    if (!this.submitting()) {
      this.closed.emit();
    }
  }

  onBackdropClick(event: MouseEvent): void {
    if (event.target === event.currentTarget && !this.submitting()) {
      this.closed.emit();
    }
  }

  submit(): void {
    if (this.submitting() || this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const raw = this.form.getRawValue();
    const trimmedMessage = raw.message.trim();
    if (trimmedMessage.length < 5) {
      this.form.controls.message.setErrors({ minlength: true });
      this.form.controls.message.markAsTouched();
      return;
    }

    let guestPayload: { full_name?: string; mobile?: string; email?: string } = {};
    if (!this.isAuthenticated()) {
      const fullName = raw.full_name.trim();
      const mobile = raw.mobile.trim();
      const email = raw.email.trim();
      const mobileDigits = mobile.replace(/\D/g, '');
      if (!fullName) {
        this.submitError.set('Please enter your full name.');
        return;
      }
      if (mobileDigits.length < 8 || mobileDigits.length > 15) {
        this.submitError.set('Please enter a valid mobile number (8 to 15 digits).');
        return;
      }
      guestPayload = {
        full_name: fullName,
        mobile,
        ...(email ? { email } : {}),
      };
      try {
        globalThis.sessionStorage?.setItem(
          'bbg_visitor_contact_v1',
          JSON.stringify(guestPayload),
        );
      } catch {
        // Ignore storage errors
      }
    }

    const defaultSubject = this.productName()
      ? `Enquiry about ${this.productName()}`
      : `General enquiry for ${this.businessName()}`;
    const subject = (raw.subject.trim() || defaultSubject).slice(0, 180);

    this.submitting.set(true);
    this.submitError.set('');

    this.enquiryApi
      .createEnquiry({
        business_slug: this.businessSlug(),
        ...(this.productId() ? { product_id: this.productId()! } : {}),
        subject,
        message: trimmedMessage,
        ...guestPayload,
      })
      .subscribe({
        next: (res) => {
          this.submitting.set(false);
          if (res.status === 'SUCCESS' && !Array.isArray(res.data) && res.data?.id) {
            const result = {
              id: res.data.id,
              enquiry_number: res.data.enquiry_number,
            };
            this.submittedResult.set(result);
            this.submitted.emit(result);
            this.notifications.success('Enquiry sent to ' + this.businessName() + '.');
          } else {
            const msg = res.msgArr?.[0] ?? 'Unable to submit enquiry. Please try again.';
            this.submitError.set(msg);
            this.notifications.error(msg);
          }
        },
        error: () => {
          this.submitting.set(false);
          const msg = 'Network error while sending enquiry. Your message has been preserved.';
          this.submitError.set(msg);
          this.notifications.error(msg);
        },
      });
  }

  openEnquiryThread(): void {
    const result = this.submittedResult();
    this.closed.emit();
    void this.router.navigate(['/dashboard/enquiries'], {
      queryParams: result ? { enquiryId: result.id } : undefined,
    });
  }

  close(): void {
    if (!this.submitting()) {
      this.closed.emit();
    }
  }
}
