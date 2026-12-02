import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  HostListener,
  effect,
  inject,
  viewChild,
} from '@angular/core';
import { ConfirmationService } from './confirmation.service';

@Component({
  selector: 'app-confirmation-dialog',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './confirmation-dialog.component.html',
  styleUrl: './confirmation-dialog.component.scss',
})
export class ConfirmationDialogComponent {
  protected readonly confirmation = inject(ConfirmationService);
  private readonly dialogRef = viewChild<ElementRef<HTMLElement>>('dialogPanel');

  constructor() {
    effect(() => {
      const state = this.confirmation.state();
      if (state) {
        setTimeout(() => {
          const panel = this.dialogRef()?.nativeElement;
          if (!panel) return;
          const focusable = panel.querySelector<HTMLElement>(
            'textarea, input, button:not([disabled])',
          );
          (focusable ?? panel).focus();
        }, 0);
      }
    });
  }

  @HostListener('document:keydown', ['$event'])
  onKeyDown(event: KeyboardEvent): void {
    const state = this.confirmation.state();
    if (!state) return;

    if (event.key === 'Escape') {
      if (!state.loading) {
        event.preventDefault();
        this.confirmation.cancel();
      }
      return;
    }

    if (event.key === 'Tab') {
      const panel = this.dialogRef()?.nativeElement;
      if (!panel) return;
      const focusables = Array.from(
        panel.querySelectorAll<HTMLElement>(
          'button:not([disabled]), input:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
      );
      if (focusables.length === 0) return;

      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      const active = document.activeElement;

      if (event.shiftKey && (active === first || !panel.contains(active))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (active === last || !panel.contains(active))) {
        event.preventDefault();
        first.focus();
      }
    }
  }

  onBackdropClick(): void {
    const state = this.confirmation.state();
    if (!state || state.loading || !state.options.dismissOnBackdrop) return;
    this.confirmation.cancel();
  }

  isConfirmDisabled(): boolean {
    const state = this.confirmation.state();
    if (!state || state.loading) return true;
    if (state.options.requireReason && !state.reason.trim()) return true;
    const expectedTyped = state.options.typedConfirmationText?.trim();
    if (expectedTyped && state.typedValue.trim() !== expectedTyped) return true;
    return false;
  }
}
