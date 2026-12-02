import { ChangeDetectionStrategy, Component, computed, input, output } from '@angular/core';
import { ToastRecord } from './notification.models';

@Component({
  selector: 'app-toast-card',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './toast-card.component.html',
  styleUrl: './toast-card.component.scss',
})
export class ToastCardComponent {
  readonly toast = input.required<ToastRecord>();

  readonly dismissRequested = output<string>();
  readonly togglePauseRequested = output<string>();
  readonly toggleCollapseRequested = output<string>();
  readonly hoverChanged = output<{ id: string; hovering: boolean }>();

  readonly livePoliteness = computed<'assertive' | 'polite'>(() =>
    this.toast().type === 'error' ? 'assertive' : 'polite',
  );

  readonly ariaRole = computed<'alert' | 'status'>(() =>
    this.toast().type === 'error' ? 'alert' : 'status',
  );

  onActionClick(): void {
    const action = this.toast().action;
    if (!action) return;
    action.callback();
    this.dismissRequested.emit(this.toast().id);
  }
}
