import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { NotificationService } from './notification.service';
import { ToastCardComponent } from './toast-card.component';

@Component({
  selector: 'app-toast-host',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ToastCardComponent],
  template: `
    @if (notifications.toasts().length > 0) {
      <section class="bbg-toast-host" aria-label="Notifications">
        @for (toast of notifications.toasts(); track toast.id) {
          <app-toast-card
            [toast]="toast"
            (dismissRequested)="notifications.dismiss($event)"
            (togglePauseRequested)="notifications.togglePause($event)"
            (toggleCollapseRequested)="notifications.toggleCollapse($event)"
            (hoverChanged)="notifications.setHovering($event.id, $event.hovering)"
          />
        }
      </section>
    }
  `,
  styles: [
    `
      :host {
        display: contents;
      }

      .bbg-toast-host {
        position: fixed;
        top: calc(var(--bbg-header-height, 56px) + env(safe-area-inset-top, 0px) + 12px);
        right: 16px;
        z-index: 2000;
        width: min(400px, calc(100vw - 32px));
        display: flex;
        flex-direction: column;
        gap: 10px;
        background: transparent;
        border: 0;
        box-shadow: none;
        padding: 0;
        margin: 0;
        pointer-events: none;
      }

      @media (max-width: 1023px) {
        .bbg-toast-host {
          right: 14px;
          width: min(372px, calc(100vw - 28px));
        }
      }

      @media (max-width: 640px) {
        .bbg-toast-host {
          top: calc(var(--bbg-header-height, 52px) + env(safe-area-inset-top, 0px) + 10px);
          left: 12px;
          right: 12px;
          width: auto;
          gap: 8px;
        }
      }
    `,
  ],
})
export class ToastHostComponent {
  protected readonly notifications = inject(NotificationService);
}
