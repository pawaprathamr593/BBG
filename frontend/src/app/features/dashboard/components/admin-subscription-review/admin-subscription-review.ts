import {
  ChangeDetectionStrategy,
  Component,
  HostListener,
  OnInit,
  computed,
  inject,
  input,
  signal,
} from '@angular/core';
import { AuthService } from '../../../../core/auth/auth.service';
import {
  AdminPlanOption,
  AdminReviewAttachment,
  AdminSubscriptionApiService,
  AdminSubscriptionDetailResponse,
  AdminSubscriptionListItem,
  AdminSubscriptionProof,
} from '../../../../core/subscription/admin-subscription-api.service';
import { BcnBadgeComponent } from '../../../../shared/components/bcn-badge/bcn-badge.component';
import { EmptyStateComponent } from '../../../../shared/components/empty-state/empty-state.component';
import { PaginationComponent } from '../../../../shared/components/pagination/pagination.component';
import { StatusBadgeComponent } from '../../../../shared/components/status-badge/status-badge.component';

@Component({
  selector: 'app-admin-subscription-review',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [BcnBadgeComponent, EmptyStateComponent, PaginationComponent, StatusBadgeComponent],
  templateUrl: './admin-subscription-review.html',
  styleUrl: './admin-subscription-review.scss',
})
export class AdminSubscriptionReviewComponent implements OnInit {
  private readonly api = inject(AdminSubscriptionApiService);
  private readonly auth = inject(AuthService);

  readonly canApprove = input<boolean>(false);

  // Listing & filter state
  readonly items = signal<AdminSubscriptionListItem[]>([]);
  readonly plans = signal<AdminPlanOption[]>([]);
  readonly loading = signal(false);
  readonly error = signal('');
  readonly notice = signal('');

  readonly statusFilter = signal('ALL');
  readonly searchFilter = signal('');
  readonly tenantFilter = signal('');
  readonly planFilter = signal(0);
  readonly submittedFrom = signal('');
  readonly submittedTo = signal('');
  readonly reviewedFrom = signal('');
  readonly reviewedTo = signal('');

  readonly currentPage = signal(1);
  readonly pageSize = signal(15);
  readonly totalItems = signal(0);

  // Review drawer state
  readonly drawerOpen = signal(false);
  readonly detailLoading = signal(false);
  readonly detailError = signal('');
  readonly detailNotice = signal('');
  readonly detail = signal<AdminSubscriptionDetailResponse | null>(null);
  readonly previewUrl = signal<string | null>(null);
  readonly previewTitle = signal('');

  // Standalone admin supporting attachment state
  readonly attachmentFile = signal<File | null>(null);
  readonly attachmentPreviewUrl = signal<string | null>(null);
  readonly attachmentNote = signal('');
  readonly uploadingAttachment = signal(false);

  // Approve / Reject decision form state
  readonly decisionMode = signal<'approve' | 'reject'>('approve');
  readonly decisionReason = signal('');
  readonly decisionEndsOn = signal('');
  readonly decisionAttachmentFile = signal<File | null>(null);
  readonly decisionAttachmentPreviewUrl = signal<string | null>(null);
  readonly decisionAttachmentNote = signal('');
  readonly awaitingDecisionConfirm = signal(false);
  readonly submittingDecision = signal(false);

  readonly statusTabs: ReadonlyArray<{ value: string; label: string }> = [
    { value: 'ALL', label: 'All Requests' },
    { value: 'PENDING', label: 'Pending Review' },
    { value: 'RESUBMITTED', label: 'Resubmitted' },
    { value: 'REJECTED', label: 'Rejected' },
    { value: 'ACTIVE', label: 'Active' },
    { value: 'EXPIRED', label: 'Expired' },
    { value: 'CANCELLED', label: 'Cancelled' },
  ];

  readonly isPendingRecord = computed<boolean>(() => {
    const status = this.detail()?.subscription.subscription_status ?? '';
    return status.toUpperCase() === 'PENDING';
  });

  readonly isResubmittedRecord = computed<boolean>(() => {
    const flag = this.detail()?.subscription.is_resubmission;
    return flag === 1 || flag === true;
  });

  async ngOnInit(): Promise<void> {
    await Promise.all([this.loadPlans(), this.loadList()]);
  }

  @HostListener('document:keydown.escape')
  onEscapeKey(): void {
    if (this.previewUrl()) {
      this.closeFilePreview();
      return;
    }
    if (this.drawerOpen() && !this.submittingDecision() && !this.uploadingAttachment()) {
      this.closeReviewDrawer();
    }
  }

  async loadPlans(): Promise<void> {
    try {
      const plans = await this.api.listPlans();
      this.plans.set(plans);
    } catch {
      // Non-blocking if plans filter cannot load
    }
  }

  async loadList(): Promise<void> {
    if (this.loading()) return;
    this.loading.set(true);
    this.error.set('');
    try {
      const response = await this.api.listSubscriptions({
        status: this.statusFilter(),
        search: this.searchFilter().trim(),
        tenant_identifier: this.tenantFilter().trim(),
        ...(this.planFilter() > 0 ? { plan_id: this.planFilter() } : {}),
        ...(this.submittedFrom() ? { submitted_from: this.submittedFrom() } : {}),
        ...(this.submittedTo() ? { submitted_to: this.submittedTo() } : {}),
        ...(this.reviewedFrom() ? { reviewed_from: this.reviewedFrom() } : {}),
        ...(this.reviewedTo() ? { reviewed_to: this.reviewedTo() } : {}),
        page: this.currentPage(),
        page_size: this.pageSize(),
      });
      this.items.set(response.items ?? []);
      this.totalItems.set(Number(response.pagination?.total ?? 0));
    } catch (err) {
      this.error.set(this.auth.errorMessage(err));
    } finally {
      this.loading.set(false);
    }
  }

  selectStatusTab(status: string): void {
    if (this.statusFilter() === status) return;
    this.statusFilter.set(status);
    this.currentPage.set(1);
    void this.loadList();
  }

  onSearchInput(event: Event): void {
    this.searchFilter.set((event.target as HTMLInputElement).value);
  }

  onTenantInput(event: Event): void {
    this.tenantFilter.set((event.target as HTMLInputElement).value);
  }

  onPlanChange(event: Event): void {
    this.planFilter.set(Number((event.target as HTMLSelectElement).value));
    this.currentPage.set(1);
    void this.loadList();
  }

  onDateFilterChange(
    field: 'submittedFrom' | 'submittedTo' | 'reviewedFrom' | 'reviewedTo',
    event: Event,
  ): void {
    const val = (event.target as HTMLInputElement).value;
    if (field === 'submittedFrom') this.submittedFrom.set(val);
    else if (field === 'submittedTo') this.submittedTo.set(val);
    else if (field === 'reviewedFrom') this.reviewedFrom.set(val);
    else this.reviewedTo.set(val);
  }

  applyFilters(): void {
    this.currentPage.set(1);
    void this.loadList();
  }

  resetFilters(): void {
    this.statusFilter.set('ALL');
    this.searchFilter.set('');
    this.tenantFilter.set('');
    this.planFilter.set(0);
    this.submittedFrom.set('');
    this.submittedTo.set('');
    this.reviewedFrom.set('');
    this.reviewedTo.set('');
    this.currentPage.set(1);
    void this.loadList();
  }

  onPageChange(page: number): void {
    if (page === this.currentPage() || this.loading()) return;
    this.currentPage.set(page);
    void this.loadList();
  }

  isResubmission(item: AdminSubscriptionListItem): boolean {
    return item.is_resubmission === 1 || item.is_resubmission === true;
  }

  async openReview(subscriptionId: number): Promise<void> {
    this.drawerOpen.set(true);
    this.detailLoading.set(true);
    this.detailError.set('');
    this.detailNotice.set('');
    this.detail.set(null);
    this.resetAttachmentState();
    this.resetDecisionState('approve');
    try {
      const loaded = await this.api.getSubscriptionDetail(subscriptionId);
      this.detail.set(loaded);
      this.initializeCalculatedEnd(loaded.subscription.billing_cycle);
    } catch (err) {
      this.detailError.set(this.auth.errorMessage(err));
    } finally {
      this.detailLoading.set(false);
    }
  }

  closeReviewDrawer(): void {
    if (this.submittingDecision() || this.uploadingAttachment()) return;
    this.drawerOpen.set(false);
    this.detail.set(null);
    this.detailError.set('');
    this.detailNotice.set('');
    this.resetAttachmentState();
    this.resetDecisionState('approve');
    this.closeFilePreview();
  }

  openFilePreview(url: string | null | undefined, title: string): void {
    if (!url) return;
    this.previewUrl.set(url);
    this.previewTitle.set(title);
  }

  closeFilePreview(): void {
    this.previewUrl.set(null);
    this.previewTitle.set('');
  }

  isImageUrl(url: string | null): boolean {
    if (!url) return false;
    const clean = url.split('?')[0].toLowerCase();
    return clean.endsWith('.jpg') || clean.endsWith('.jpeg') || clean.endsWith('.png') || clean.endsWith('.webp');
  }

  formatBytes(bytes: number): string {
    if (!bytes || bytes < 1024) return `${bytes || 0} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  }

  // Standalone supporting attachment handlers
  onAttachmentFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';
    if (!file) return;
    const validationErr = this.validateSupportingFile(file);
    if (validationErr) {
      this.detailError.set(validationErr);
      return;
    }
    this.detailError.set('');
    this.revokeObjectUrl(this.attachmentPreviewUrl());
    this.attachmentPreviewUrl.set(
      file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
    );
    this.attachmentFile.set(file);
  }

  onAttachmentNoteInput(event: Event): void {
    this.attachmentNote.set((event.target as HTMLInputElement).value);
  }

  resetAttachmentState(): void {
    this.revokeObjectUrl(this.attachmentPreviewUrl());
    this.attachmentPreviewUrl.set(null);
    this.attachmentFile.set(null);
    this.attachmentNote.set('');
  }

  async uploadSupportingAttachment(): Promise<void> {
    const current = this.detail();
    const file = this.attachmentFile();
    if (!current || !file || this.uploadingAttachment()) return;
    const validationErr = this.validateSupportingFile(file);
    if (validationErr) {
      this.detailError.set(validationErr);
      return;
    }
    this.uploadingAttachment.set(true);
    this.detailError.set('');
    this.detailNotice.set('');
    try {
      const saved: AdminReviewAttachment = await this.api.uploadReviewAttachment(
        current.subscription.id,
        file,
        this.attachmentNote(),
      );
      this.detailNotice.set(`Supporting review attachment "${saved.original_file_name}" uploaded.`);
      this.resetAttachmentState();
      const refreshed = await this.api.getSubscriptionDetail(current.subscription.id);
      this.detail.set(refreshed);
      await this.loadList();
    } catch (err) {
      this.detailError.set(this.auth.errorMessage(err));
    } finally {
      this.uploadingAttachment.set(false);
    }
  }

  // Decision handlers
  switchDecisionMode(mode: 'approve' | 'reject'): void {
    if (this.submittingDecision()) return;
    this.decisionMode.set(mode);
    this.awaitingDecisionConfirm.set(false);
    this.detailError.set('');
  }

  onDecisionReasonInput(event: Event): void {
    this.decisionReason.set((event.target as HTMLTextAreaElement).value);
    this.awaitingDecisionConfirm.set(false);
  }

  onDecisionEndsOnInput(event: Event): void {
    this.decisionEndsOn.set((event.target as HTMLInputElement).value);
    this.awaitingDecisionConfirm.set(false);
  }

  onDecisionAttachmentSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';
    if (!file) return;
    const validationErr = this.validateSupportingFile(file);
    if (validationErr) {
      this.detailError.set(validationErr);
      return;
    }
    this.detailError.set('');
    this.revokeObjectUrl(this.decisionAttachmentPreviewUrl());
    this.decisionAttachmentPreviewUrl.set(
      file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
    );
    this.decisionAttachmentFile.set(file);
  }

  onDecisionAttachmentNoteInput(event: Event): void {
    this.decisionAttachmentNote.set((event.target as HTMLInputElement).value);
  }

  clearDecisionAttachment(): void {
    this.revokeObjectUrl(this.decisionAttachmentPreviewUrl());
    this.decisionAttachmentPreviewUrl.set(null);
    this.decisionAttachmentFile.set(null);
    this.decisionAttachmentNote.set('');
  }

  requestDecisionConfirmation(): void {
    const reason = this.decisionReason().trim();
    if (!reason) {
      this.detailError.set(
        this.decisionMode() === 'approve'
          ? 'An approval reason or verification comment is required before confirming.'
          : 'A clear rejection reason is required before confirming.',
      );
      return;
    }
    this.detailError.set('');
    this.awaitingDecisionConfirm.set(true);
  }

  cancelDecisionConfirmation(): void {
    this.awaitingDecisionConfirm.set(false);
  }

  async executeConfirmedDecision(): Promise<void> {
    const current = this.detail();
    const reason = this.decisionReason().trim();
    if (!current || !reason || this.submittingDecision()) return;

    this.submittingDecision.set(true);
    this.detailError.set('');
    this.detailNotice.set('');
    try {
      const subId = current.subscription.id;
      let stagedPath: string | null = null;
      let stagedName: string | null = null;
      const inlineFile = this.decisionAttachmentFile();
      if (inlineFile) {
        stagedPath = await this.api.stageAttachmentUpload(subId, inlineFile);
        stagedName = inlineFile.name;
      }

      if (this.decisionMode() === 'approve') {
        const endsOnFormatted = this.decisionEndsOn()
          ? this.decisionEndsOn().replace('T', ' ') + ':00'
          : null;
        const result = await this.api.approveSubscription({
          subscription_id: subId,
          reason,
          ends_on: endsOnFormatted,
          attachment_file_path: stagedPath,
          attachment_original_file_name: stagedName,
          attachment_note: this.decisionAttachmentNote().trim() || null,
        });
        const bcnLabel = result.bcn ? ` · BCN: ${result.bcn}` : '';
        this.detailNotice.set(`Subscription approved${bcnLabel}.`);
        this.notice.set(`Subscription request approved${bcnLabel}.`);
      } else {
        await this.api.rejectSubscription({
          subscription_id: subId,
          reason,
          attachment_file_path: stagedPath,
          attachment_original_file_name: stagedName,
          attachment_note: this.decisionAttachmentNote().trim() || null,
        });
        this.detailNotice.set('Subscription rejected and reason recorded.');
        this.notice.set('Subscription request rejected.');
      }

      this.resetDecisionState(this.decisionMode());
      const refreshed = await this.api.getSubscriptionDetail(subId);
      this.detail.set(refreshed);
      await this.loadList();
    } catch (err) {
      this.detailError.set(this.auth.errorMessage(err));
    } finally {
      this.submittingDecision.set(false);
      this.awaitingDecisionConfirm.set(false);
    }
  }

  trackProof(_index: number, proof: AdminSubscriptionProof): number {
    return proof.id;
  }

  private resetDecisionState(mode: 'approve' | 'reject'): void {
    this.decisionMode.set(mode);
    this.decisionReason.set('');
    this.decisionEndsOn.set('');
    this.awaitingDecisionConfirm.set(false);
    this.clearDecisionAttachment();
  }

  private initializeCalculatedEnd(billingCycle: string): void {
    const now = new Date();
    const cycle = (billingCycle || 'QUARTERLY').toUpperCase().trim();
    const months =
      cycle === 'MONTHLY'
        ? 1
        : cycle === 'HALF_YEARLY'
          ? 6
          : cycle === 'YEARLY' || cycle === 'ANNUAL'
            ? 12
            : 3;
    const totalMonths = now.getFullYear() * 12 + now.getMonth() + months;
    const targetYear = Math.floor(totalMonths / 12);
    const targetMonth = totalMonths % 12;
    const maxDay = new Date(targetYear, targetMonth + 1, 0).getDate();
    const targetDay = Math.min(now.getDate(), maxDay);
    const end = new Date(now.getTime());
    end.setFullYear(targetYear, targetMonth, targetDay);
    const pad = (n: number): string => String(n).padStart(2, '0');
    this.decisionEndsOn.set(
      `${end.getFullYear()}-${pad(end.getMonth() + 1)}-${pad(end.getDate())}T${pad(end.getHours())}:${pad(end.getMinutes())}`,
    );
  }

  private validateSupportingFile(file: File): string | null {
    const allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    if (!allowed.includes(file.type.toLowerCase())) {
      return 'Only JPG, PNG, WebP or PDF files are supported for review attachments.';
    }
    if (file.size < 1 || file.size > 10 * 1024 * 1024) {
      return 'Attachment file size must be between 1 byte and 10 MB.';
    }
    return null;
  }

  private revokeObjectUrl(url: string | null): void {
    if (url && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
      URL.revokeObjectURL(url);
    }
  }
}
