import {
  ChangeDetectionStrategy,
  Component,
  HostListener,
  effect,
  inject,
  input,
  output,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ConfirmationService } from '../../../../core/notifications/confirmation.service';
import { NotificationService } from '../../../../core/notifications/notification.service';
import { WorkspaceDrawer } from '../../../../shared/workspace-drawer/workspace-drawer';
import {
  ModerationActionType,
  ModerationReportDetail,
  ModerationScope,
  REPORT_REASONS,
} from '../../models/moderation.model';
import { ModerationApiService } from '../../services/moderation-api.service';

const ACTION_LABELS: Record<ModerationActionType, string> = {
  MARK_UNDER_REVIEW: 'Mark Under Review',
  RESOLVE_REPORT: 'Resolve Report',
  REJECT_REPORT: 'Reject Report',
  DISMISS_REPORT: 'Dismiss Report',
  ESCALATE_TO_ADMIN: 'Escalate to Platform Admin',
  HIDE_CONTENT: 'Hide / Unpublish Content',
  RESTORE_CONTENT: 'Restore Content',
  ADD_INTERNAL_NOTE: 'Add Internal Note',
  CLOSE_REPORT: 'Close Report',
};

const DESTRUCTIVE_OR_SENSITIVE: ReadonlySet<ModerationActionType> = new Set([
  'HIDE_CONTENT',
  'RESTORE_CONTENT',
  'ESCALATE_TO_ADMIN',
  'CLOSE_REPORT',
]);

@Component({
  selector: 'app-report-details-dialog',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [FormsModule, WorkspaceDrawer],
  templateUrl: './report-details-dialog.component.html',
  styleUrl: './report-details-dialog.component.scss',
})
export class ReportDetailsDialogComponent {
  readonly scope = input.required<ModerationScope>();
  readonly reportId = input<number | null>(null);
  readonly tenantId = input<number | null>(null);

  readonly closed = output<void>();
  readonly actionApplied = output<number>();

  private readonly api = inject(ModerationApiService);
  private readonly toast = inject(NotificationService);
  private readonly confirm = inject(ConfirmationService);

  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly detail = signal<ModerationReportDetail | null>(null);

  protected readonly selectedAction = signal<ModerationActionType>('MARK_UNDER_REVIEW');
  protected readonly actionReason = signal('');
  protected readonly internalNote = signal('');
  protected readonly submitting = signal(false);
  protected readonly actionError = signal<string | null>(null);

  constructor() {
    effect(() => {
      const id = this.reportId();
      const scope = this.scope();
      const tenantId = this.tenantId();
      if (id && id > 0) {
        void this.loadDetail(scope, id, tenantId);
      } else {
        this.detail.set(null);
        this.error.set(null);
      }
    });
  }

  protected actionLabel(action: ModerationActionType): string {
    return ACTION_LABELS[action] ?? action;
  }

  protected reasonLabel(code: string): string {
    return REPORT_REASONS.find((r) => r.code === code)?.label ?? code;
  }

  protected close(): void {
    if (this.submitting()) return;
    this.closed.emit();
  }

  @HostListener('document:keydown.escape')
  protected onEscape(): void {
    if (this.reportId()) {
      this.close();
    }
  }

  protected async reload(): Promise<void> {
    const id = this.reportId();
    if (!id) return;
    await this.loadDetail(this.scope(), id, this.tenantId());
  }

  protected async submitAction(): Promise<void> {
    const current = this.detail();
    if (!current || this.submitting()) return;

    const action = this.selectedAction();
    const reason = this.actionReason().trim();
    const note = this.internalNote().trim();

    this.actionError.set(null);
    if (reason.length < 3) {
      this.actionError.set('Please enter a moderation reason (at least 3 characters).');
      return;
    }

    if (DESTRUCTIVE_OR_SENSITIVE.has(action)) {
      const result = await this.confirm.confirm({
        type: action === 'HIDE_CONTENT' ? 'destructive' : 'standard',
        title: this.actionLabel(action),
        message: `Are you sure you want to perform "${this.actionLabel(action)}" on Report #${current.report.report_id}?`,
        confirmText: 'Confirm',
        cancelText: 'Cancel',
      });
      if (!result.confirmed) return;
    }

    this.submitting.set(true);
    try {
      await this.api.applyAction(this.scope(), {
        report_id: current.report.report_id,
        action_type: action,
        reason,
        ...(note ? { internal_note: note } : {}),
        ...(this.tenantId() ? { tenant_id: this.tenantId() } : {}),
      });
      this.toast.success(`Moderation action "${this.actionLabel(action)}" recorded.`, 'Moderation Updated');
      this.actionReason.set('');
      this.internalNote.set('');
      await this.loadDetail(this.scope(), current.report.report_id, this.tenantId());
      this.actionApplied.emit(current.report.report_id);
    } catch (error) {
      this.actionError.set(
        error instanceof Error ? error.message : 'Unable to apply moderation action.',
      );
    } finally {
      this.submitting.set(false);
    }
  }

  private async loadDetail(
    scope: ModerationScope,
    reportId: number,
    tenantId: number | null,
  ): Promise<void> {
    this.loading.set(true);
    this.error.set(null);
    this.actionError.set(null);
    try {
      const data = await this.api.getReportDetail(scope, reportId, tenantId);
      this.detail.set(data);
      if (data.permitted_actions.length > 0) {
        this.selectedAction.set(data.permitted_actions[0]);
      }
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to load report details.');
    } finally {
      this.loading.set(false);
    }
  }
}
