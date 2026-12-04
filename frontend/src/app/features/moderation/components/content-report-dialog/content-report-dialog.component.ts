import {
  ChangeDetectionStrategy,
  Component,
  HostListener,
  effect,
  inject,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { NotificationService } from '../../../../core/notifications/notification.service';
import { REPORT_REASONS } from '../../models/moderation.model';
import { ContentReportModalService } from '../../services/content-report-modal.service';
import { ModerationApiService } from '../../services/moderation-api.service';

@Component({
  selector: 'app-content-report-dialog',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [FormsModule],
  templateUrl: './content-report-dialog.component.html',
  styleUrl: './content-report-dialog.component.scss',
})
export class ContentReportDialogComponent {
  protected readonly modal = inject(ContentReportModalService);
  private readonly api = inject(ModerationApiService);
  private readonly toast = inject(NotificationService);

  protected readonly reasons = REPORT_REASONS;
  protected readonly selectedReason = signal<string>('SPAM');
  protected readonly reportTitle = signal<string>('');
  protected readonly reportDescription = signal<string>('');
  protected readonly submitting = signal<boolean>(false);
  protected readonly formError = signal<string | null>(null);
  protected readonly titleError = signal<string | null>(null);
  protected readonly descriptionError = signal<string | null>(null);

  constructor() {
    effect(() => {
      if (this.modal.target()) {
        this.selectedReason.set('SPAM');
        this.reportTitle.set('');
        this.reportDescription.set('');
        this.formError.set(null);
        this.titleError.set(null);
        this.descriptionError.set(null);
      }
    });
  }

  protected contentTypeLabel(type: string): string {
    switch (type) {
      case 'BUSINESS':
        return 'Business';
      case 'PRODUCT':
        return 'Product';
      case 'POST':
        return 'Promotion';
      case 'REVIEW':
        return 'Review';
      case 'COMMENT':
        return 'Comment';
      default:
        return type;
    }
  }

  protected close(): void {
    if (this.submitting()) return;
    this.modal.close();
  }

  @HostListener('document:keydown.escape')
  protected onEscape(): void {
    if (this.modal.target()) {
      this.close();
    }
  }

  protected async submit(): Promise<void> {
    const target = this.modal.target();
    if (!target || this.submitting()) {
      return;
    }

    this.formError.set(null);
    this.titleError.set(null);
    this.descriptionError.set(null);

    const reason = this.selectedReason().trim();
    const title = this.reportTitle().trim();
    const description = this.reportDescription().trim();

    let valid = true;
    if (!reason) {
      this.formError.set('Please select a report reason.');
      valid = false;
    }
    if (title.length < 5 || title.length > 200) {
      this.titleError.set('Report title must be between 5 and 200 characters.');
      valid = false;
    }
    if (description.length < 10 || description.length > 1000) {
      this.descriptionError.set('Report description must be between 10 and 1000 characters.');
      valid = false;
    }
    if (!valid) {
      return;
    }

    this.submitting.set(true);
    try {
      await this.api.createReport({
        content_type: target.contentType,
        content_id: target.contentId,
        report_reason: reason,
        report_title: title,
        report_description: description,
      });
      this.modal.close();
      this.toast.success('Report submitted for moderation review.', 'Report Submitted');
    } catch (error) {
      this.formError.set(
        error instanceof Error ? error.message : 'Unable to submit report. Please try again.',
      );
    } finally {
      this.submitting.set(false);
    }
  }
}
