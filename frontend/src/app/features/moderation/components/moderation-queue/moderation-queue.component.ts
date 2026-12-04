import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  input,
  signal,
  untracked,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import {
  ModerationReportItem,
  ModerationScope,
  REPORT_REASONS,
} from '../../models/moderation.model';
import { ModerationApiService } from '../../services/moderation-api.service';
import { ReportDetailsDialogComponent } from '../report-details-dialog/report-details-dialog.component';
import { SkeletonLoaderComponent } from '../../../../shared/components/skeleton-loader/skeleton-loader.component';
import {
  WorkspaceRecordCardModel,
  WorkspaceRecordsModule,
} from '../../../dashboard/components/workspace-records-module/workspace-records-module';

const STATUS_OPTIONS = [
  'OPEN',
  'UNDER_REVIEW',
  'ESCALATED',
  'RESOLVED',
  'ACTION_TAKEN',
  'REJECTED',
  'DISMISSED',
  'CLOSED',
] as const;

@Component({
  selector: 'app-moderation-queue',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    ReportDetailsDialogComponent,
    SkeletonLoaderComponent,
    WorkspaceRecordsModule,
  ],
  templateUrl: './moderation-queue.component.html',
  styleUrl: './moderation-queue.component.scss',
})
export class ModerationQueueComponent {
  readonly scope = input.required<ModerationScope>();
  readonly tenantId = input<number | null>(null);

  private readonly api = inject(ModerationApiService);

  protected readonly reasons = REPORT_REASONS;
  protected readonly statuses = STATUS_OPTIONS;

  protected readonly search = signal('');
  protected readonly contentType = signal('');
  protected readonly reportStatus = signal('');
  protected readonly reportReason = signal('');
  protected readonly dateFrom = signal('');
  protected readonly dateTo = signal('');

  protected readonly page = signal(1);
  protected readonly pageSize = signal(20);
  protected readonly total = signal(0);
  protected readonly items = signal<ModerationReportItem[]>([]);
  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly selectedReportId = signal<number | null>(null);

  protected readonly totalPages = computed(() =>
    Math.max(1, Math.ceil(this.total() / this.pageSize())),
  );

  protected readonly recordCardModels = computed<WorkspaceRecordCardModel[]>(() =>
    this.items().map((item) => ({
      id: item.report_id,
      record: item as unknown as Record<string, unknown>,
      title: item.content_title || item.report_title || `${item.content_type} Report`,
      subtitle: [item.business_name, item.content_type, this.reasonLabel(item.report_reason)]
        .filter(Boolean)
        .join(' · '),
      status: item.report_status,
      statusClass: '',
      fields: [
        { key: 'content_type', label: 'Type', value: item.content_type },
        { key: 'report_reason', label: 'Reason', value: this.reasonLabel(item.report_reason) },
        { key: 'business_name', label: 'Business', value: item.business_name || '—' },
        { key: 'reporter_name', label: 'Reporter', value: item.reporter_name || '—' },
        { key: 'created_on', label: 'Submitted', value: item.created_on },
      ],
      bcn: null,
      showBcn: false,
      showDetail: true,
      showSubscriptionReview: false,
      paymentQr: null,
      media: [],
      showProofUpload: false,
      proofFileName: null,
      actions: [],
    })),
  );

  constructor() {
    effect(() => {
      const scope = this.scope();
      const tenantId = this.tenantId();
      void scope;
      void tenantId;
      untracked(() => {
        this.page.set(1);
        this.selectedReportId.set(null);
        void this.load();
      });
    });
  }

  protected applyFilters(): void {
    this.page.set(1);
    void this.load();
  }

  protected resetFilters(): void {
    this.search.set('');
    this.contentType.set('');
    this.reportStatus.set('');
    this.reportReason.set('');
    this.dateFrom.set('');
    this.dateTo.set('');
    this.page.set(1);
    void this.load();
  }

  protected goToPage(nextPage: number): void {
    if (nextPage < 1 || nextPage > this.totalPages() || nextPage === this.page()) {
      return;
    }
    this.page.set(nextPage);
    void this.load();
  }

  protected onPageSizeChange(nextSize: number): void {
    if (nextSize === this.pageSize()) {
      return;
    }
    this.pageSize.set(nextSize);
    this.page.set(1);
    void this.load();
  }

  protected openDetails(reportId: number): void {
    this.selectedReportId.set(reportId);
  }

  protected openRecordDetails(record: Record<string, unknown>): void {
    const reportId = Number(record['report_id'] ?? 0);
    if (reportId > 0) {
      this.openDetails(reportId);
    }
  }

  protected closeDetails(): void {
    this.selectedReportId.set(null);
  }

  protected onActionApplied(): void {
    void this.load();
  }

  protected reasonLabel(code: string): string {
    return REPORT_REASONS.find((r) => r.code === code)?.label ?? code;
  }

  protected async load(): Promise<void> {
    if (this.scope() === 'OWNER' && !this.tenantId()) {
      this.items.set([]);
      this.total.set(0);
      return;
    }

    this.loading.set(true);
    this.error.set(null);
    try {
      const res = await this.api.listReports(this.scope(), {
        page: this.page(),
        page_size: this.pageSize(),
        ...(this.tenantId() ? { tenant_id: this.tenantId() } : {}),
        ...(this.search().trim() ? { search: this.search().trim() } : {}),
        ...(this.contentType() ? { content_type: this.contentType() } : {}),
        ...(this.reportStatus() ? { report_status: this.reportStatus() } : {}),
        ...(this.reportReason() ? { report_reason: this.reportReason() } : {}),
        ...(this.dateFrom() ? { date_from: this.dateFrom() } : {}),
        ...(this.dateTo() ? { date_to: this.dateTo() } : {}),
      });
      this.items.set(res.items ?? []);
      this.total.set(Number(res.pagination?.total ?? 0));
    } catch (error) {
      this.error.set(
        error instanceof Error ? error.message : 'Unable to load moderation reports.',
      );
    } finally {
      this.loading.set(false);
    }
  }
}
