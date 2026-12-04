import { ChangeDetectionStrategy, Component, HostListener, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { WhatsAppService } from '../../../core/whatsapp/whatsapp.service';

@Component({
  selector: 'app-whatsapp-capture-popup',
  standalone: true,
  imports: [FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (whatsApp.pendingCapture()) {
      <div
        class="wa-capture-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="wa-capture-title"
        (click)="onBackdrop($event)"
      >
        <div class="wa-capture-card">
          <header class="wa-capture-header">
            <div>
              <p class="wa-capture-eyebrow">WHATSAPP ENQUIRY</p>
              <h2 id="wa-capture-title">Share your contact to chat</h2>
            </div>
            <button
              type="button"
              class="wa-capture-close"
              aria-label="Close WhatsApp contact form"
              [disabled]="whatsApp.submittingCapture()"
              (click)="whatsApp.cancelCapture()"
            >
              ✕
            </button>
          </header>

          <p class="wa-capture-desc">
            Enter your name and mobile number so the business can identify your enquiry when you connect on WhatsApp.
          </p>

          @if (whatsApp.captureError()) {
            <p class="wa-capture-error" role="alert">{{ whatsApp.captureError() }}</p>
          }

          <form class="wa-capture-form" (ngSubmit)="submit()">
            <label class="wa-field">
              <span>Your name <strong aria-hidden="true">*</strong></span>
              <input
                name="fullName"
                [(ngModel)]="fullName"
                maxlength="150"
                placeholder="Enter your full name"
                required
              />
            </label>
            <label class="wa-field">
              <span>Mobile number <strong aria-hidden="true">*</strong></span>
              <input
                name="mobile"
                type="tel"
                [(ngModel)]="mobile"
                maxlength="25"
                placeholder="e.g. +91 98765 43210"
                required
              />
            </label>
            <label class="wa-field">
              <span>Email (optional)</span>
              <input
                name="email"
                type="email"
                [(ngModel)]="email"
                maxlength="190"
                placeholder="you@example.com"
              />
            </label>
            <footer class="wa-capture-actions">
              <button
                type="button"
                class="wa-btn-cancel"
                [disabled]="whatsApp.submittingCapture()"
                (click)="whatsApp.cancelCapture()"
              >
                Cancel
              </button>
              <button
                type="submit"
                class="wa-btn-submit"
                [disabled]="whatsApp.submittingCapture()"
              >
                {{ whatsApp.submittingCapture() ? 'Connecting…' : 'Continue to WhatsApp →' }}
              </button>
            </footer>
          </form>
        </div>
      </div>
    }
  `,
  styles: [
    `
      .wa-capture-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1400;
        display: grid;
        place-items: center;
        padding: 16px;
        background: rgba(15, 23, 42, 0.56);
        backdrop-filter: blur(4px);
      }
      .wa-capture-card {
        width: min(440px, 100%);
        padding: 22px;
        border-radius: 16px;
        background: var(--bbg-surface-card, #ffffff);
        color: var(--bbg-text-primary, #0f172a);
        border: 1px solid var(--bbg-border-default, #e2e8f0);
        box-shadow: 0 24px 48px rgba(15, 23, 42, 0.24);
      }
      .wa-capture-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
      }
      .wa-capture-eyebrow {
        margin: 0 0 4px;
        font-size: 0.7rem;
        font-weight: 800;
        letter-spacing: 0.1em;
        color: var(--bbg-brand-primary, #174d35);
      }
      h2 {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 800;
      }
      .wa-capture-close {
        border: 1px solid var(--bbg-border-default, #e2e8f0);
        background: transparent;
        color: var(--bbg-text-secondary, #475569);
        width: 32px;
        height: 32px;
        border-radius: 8px;
        cursor: pointer;
      }
      .wa-capture-desc {
        margin: 10px 0 14px;
        font-size: 0.86rem;
        line-height: 1.45;
        color: var(--bbg-text-secondary, #475569);
      }
      .wa-capture-error {
        margin: 0 0 12px;
        padding: 9px 12px;
        border-radius: 8px;
        background: var(--bbg-danger-soft, #fef2f2);
        color: var(--bbg-danger, #b91c1c);
        font-size: 0.84rem;
        font-weight: 600;
      }
      .wa-capture-form {
        display: grid;
        gap: 12px;
      }
      .wa-field {
        display: grid;
        gap: 5px;
        font-size: 0.82rem;
        font-weight: 600;
      }
      .wa-field strong {
        color: var(--bbg-danger, #dc2626);
      }
      .wa-field input {
        width: 100%;
        padding: 10px 12px;
        border-radius: 10px;
        border: 1px solid var(--bbg-border-default, #cbd5e1);
        background: var(--bbg-surface-page, #f8fafc);
        color: var(--bbg-text-primary, #0f172a);
        font-size: 0.92rem;
      }
      .wa-capture-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 6px;
      }
      .wa-btn-cancel {
        padding: 9px 14px;
        border-radius: 10px;
        border: 1px solid var(--bbg-border-default, #cbd5e1);
        background: transparent;
        color: var(--bbg-text-primary, #0f172a);
        font-weight: 600;
        cursor: pointer;
      }
      .wa-btn-submit {
        padding: 9px 16px;
        border-radius: 10px;
        border: none;
        background: var(--bbg-brand-primary, #174d35);
        color: #ffffff;
        font-weight: 700;
        cursor: pointer;
      }
    `,
  ],
})
export class WhatsAppCapturePopupComponent {
  readonly whatsApp = inject(WhatsAppService);
  fullName = '';
  mobile = '';
  email = '';

  @HostListener('document:keydown.escape')
  onEscape(): void {
    this.whatsApp.cancelCapture();
  }

  onBackdrop(event: MouseEvent): void {
    if (event.target === event.currentTarget) {
      this.whatsApp.cancelCapture();
    }
  }

  submit(): void {
    this.whatsApp.submitCapturedContact({
      full_name: this.fullName,
      mobile: this.mobile,
      email: this.email,
    });
  }
}
