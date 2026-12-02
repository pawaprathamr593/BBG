import { DOCUMENT } from '@angular/common';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  ElementRef,
  HostListener,
  effect,
  inject,
  input,
  output,
} from '@angular/core';

import { StatusBadgeComponent } from '../components/status-badge/status-badge.component';

@Component({
  selector: 'app-workspace-drawer',
  standalone: true,
  imports: [StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './workspace-drawer.html',
  styleUrl: './workspace-drawer.scss',
})
export class WorkspaceDrawer {
  readonly open = input(false);
  readonly title = input.required<string>();
  readonly description = input('');
  readonly eyebrow = input('');
  readonly status = input('');
  readonly width = input<'standard' | 'wide' | 'compact'>('standard');
  readonly offsetHeader = input(false);
  readonly closed = output<void>();

  private readonly document = inject(DOCUMENT);
  private readonly element = inject(ElementRef<HTMLElement>);
  private readonly destroyRef = inject(DestroyRef);
  private previousOverflow = '';
  private previousFocus: HTMLElement | null = null;
  private wasOpen = false;

  constructor() {
    this.destroyRef.onDestroy(() => {
      if (this.wasOpen) this.document.body.style.overflow = this.previousOverflow;
      if (this.previousFocus?.isConnected) this.previousFocus.focus();
    });
    effect(() => {
      const isOpen = this.open();
      if (isOpen && !this.wasOpen) {
        const activeElement = this.document.activeElement;
        this.previousFocus = activeElement?.nodeType === 1 ? (activeElement as HTMLElement) : null;
        this.previousOverflow = this.document.body.style.overflow;
        this.document.body.style.overflow = 'hidden';
        queueMicrotask(() => this.focusInitialControl());
      } else if (!isOpen && this.wasOpen) {
        this.document.body.style.overflow = this.previousOverflow;
        this.previousFocus?.focus();
        this.previousFocus = null;
      }
      this.wasOpen = isOpen;
    });
  }

  requestClose(): void {
    this.closed.emit();
  }

  @HostListener('document:keydown', ['$event'])
  onDocumentKeydown(event: KeyboardEvent): void {
    if (!this.open()) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      this.requestClose();
      return;
    }
    if (event.key !== 'Tab') return;

    const focusable = this.focusableElements();
    if (!focusable.length) {
      event.preventDefault();
      (
        this.element.nativeElement.querySelector('.workspace-drawer') as HTMLElement | null
      )?.focus();
      return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const drawer = this.element.nativeElement.querySelector(
      '.workspace-drawer',
    ) as HTMLElement | null;
    const activeElement = this.document.activeElement;
    if (!drawer?.contains(activeElement as Node)) {
      event.preventDefault();
      (event.shiftKey ? last : first).focus();
      return;
    }
    if (event.shiftKey && activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }

  private focusInitialControl(): void {
    if (!this.open()) return;
    const first = this.focusableElements()[0];
    (
      first ?? (this.element.nativeElement.querySelector('.workspace-drawer') as HTMLElement | null)
    )?.focus();
  }

  private focusableElements(): HTMLElement[] {
    return Array.from(
      this.element.nativeElement.querySelectorAll(
        '.workspace-drawer button:not([disabled]), .workspace-drawer input:not([disabled]), .workspace-drawer select:not([disabled]), .workspace-drawer textarea:not([disabled]), .workspace-drawer a[href], .workspace-drawer [tabindex="0"]',
      ) as NodeListOf<HTMLElement>,
    ).filter((element) => element.getAttribute('aria-hidden') !== 'true');
  }
}
