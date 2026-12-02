import { DestroyRef, Injectable, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs';
import { ConfirmationOptions, ConfirmationResult } from './notification.models';
import { NotificationService } from './notification.service';

export interface ActiveConfirmationState {
  options: Required<
    Pick<
      ConfirmationOptions,
      'type' | 'title' | 'message' | 'confirmText' | 'cancelText' | 'dismissOnBackdrop'
    >
  > &
    ConfirmationOptions;
  reason: string;
  typedValue: string;
  loading: boolean;
  errorMessage: string;
  previousActiveElement: HTMLElement | null;
}

@Injectable({ providedIn: 'root' })
export class ConfirmationService {
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly notifications = inject(NotificationService);

  private readonly _state = signal<ActiveConfirmationState | null>(null);
  readonly state = this._state.asReadonly();

  private pendingResolve: ((result: ConfirmationResult) => void) | null = null;

  constructor() {
    this.router.events
      .pipe(
        filter((e): e is NavigationEnd => e instanceof NavigationEnd),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe(() => {
        if (this._state() && !this._state()!.loading) {
          this.cancel();
        }
      });
  }

  confirm(options: ConfirmationOptions): Promise<ConfirmationResult> {
    if (this.pendingResolve) {
      this.pendingResolve({ confirmed: false });
      this.pendingResolve = null;
    }

    const previousActiveElement =
      typeof document !== 'undefined' && document.activeElement instanceof HTMLElement
        ? document.activeElement
        : null;

    this._state.set({
      options: {
        ...options,
        type: options.type ?? 'standard',
        confirmText: options.confirmText ?? (options.type === 'info' ? 'OK' : 'Confirm'),
        cancelText: options.cancelText ?? 'Cancel',
        dismissOnBackdrop: options.dismissOnBackdrop ?? true,
      },
      reason: options.initialReason ?? '',
      typedValue: '',
      loading: false,
      errorMessage: '',
      previousActiveElement,
    });

    return new Promise<ConfirmationResult>((resolve) => {
      this.pendingResolve = resolve;
    });
  }

  updateReason(value: string): void {
    this._state.update((s) => (s ? { ...s, reason: value, errorMessage: '' } : null));
  }

  updateTypedValue(value: string): void {
    this._state.update((s) => (s ? { ...s, typedValue: value, errorMessage: '' } : null));
  }

  cancel(): void {
    const current = this._state();
    if (!current || current.loading) return;
    this.closeWithResult({ confirmed: false });
  }

  async submit(): Promise<void> {
    const current = this._state();
    if (!current || current.loading) return;

    const reason = current.reason.trim();
    if (current.options.requireReason && !reason) {
      this._state.update((s) =>
        s ? { ...s, errorMessage: 'Please provide a reason before continuing.' } : null,
      );
      return;
    }

    const expectedTyped = current.options.typedConfirmationText?.trim();
    if (expectedTyped && current.typedValue.trim() !== expectedTyped) {
      this._state.update((s) =>
        s ? { ...s, errorMessage: `Type "${expectedTyped}" to confirm this action.` } : null,
      );
      return;
    }

    if (!current.options.onConfirm) {
      this.closeWithResult({ confirmed: true, ...(reason ? { reason } : {}) });
      return;
    }

    this._state.update((s) => (s ? { ...s, loading: true, errorMessage: '' } : null));
    try {
      await current.options.onConfirm(reason || undefined);
      this.closeWithResult({ confirmed: true, ...(reason ? { reason } : {}) });
    } catch (err) {
      const msg = err instanceof Error ? err.message : 'Unable to complete this action.';
      this._state.update((s) => (s ? { ...s, loading: false, errorMessage: msg } : null));
      this.notifications.fromApiError(err, 'Unable to complete this action.');
    }
  }

  private closeWithResult(result: ConfirmationResult): void {
    const prev = this._state()?.previousActiveElement ?? null;
    this._state.set(null);
    if (this.pendingResolve) {
      const resolve = this.pendingResolve;
      this.pendingResolve = null;
      resolve(result);
    }
    if (prev && typeof prev.focus === 'function') {
      setTimeout(() => prev.focus(), 0);
    }
  }
}
