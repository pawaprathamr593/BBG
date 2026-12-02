import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  HostListener,
  OnInit,
  computed,
  inject,
  input,
  signal,
} from '@angular/core';
import {
  AdminBusinessApiService,
  AdminBusinessAuditEntry,
  AdminBusinessDetail,
  AdminBusinessListItem,
  AdminBusinessStatusCounts,
  AdminCategoryOption,
} from '../../../../core/business/admin-business-api.service';
import { NotificationService } from '../../../../core/notifications';
import { createResponsiveViewMode, DashboardViewMode } from '../../../../core/workspace/responsive-view';
import { BcnBadgeComponent } from '../../../../shared/components/bcn-badge/bcn-badge.component';
import { EmptyStateComponent } from '../../../../shared/components/empty-state/empty-state.component';
import { PaginationComponent } from '../../../../shared/components/pagination/pagination.component';
import { StatusBadgeComponent } from '../../../../shared/components/status-badge/status-badge.component';
import { WorkspaceDrawer } from '../../../../shared/workspace-drawer/workspace-drawer';

export type BusinessActionType = 'approve' | 'reject' | 'reopen' | 'terminate' | 'reactivate';

@Component({
  selector: 'app-admin-business-management',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    BcnBadgeComponent,
    EmptyStateComponent,
    PaginationComponent,
    StatusBadgeComponent,
    WorkspaceDrawer,
  ],
  templateUrl: './admin-business-management.html',
  styleUrl: './admin-business-management.scss',
})
export class AdminBusinessManagementComponent implements OnInit {
  private readonly api = inject(AdminBusinessApiService);
  private readonly notifications = inject(NotificationService);
  private readonly responsiveView = createResponsiveViewMode(
    inject(DestroyRef),
    'bbg_admin_businesses_view',
  );

  readonly canApprove = input<boolean>(false);

  // View mode (table / grid)
  readonly viewMode = this.responsiveView.viewMode;

  // Listing & filter state
  readonly items = signal<AdminBusinessListItem[]>([]);
  readonly categories = signal<AdminCategoryOption[]>([]);
  readonly counts = signal<AdminBusinessStatusCounts>({
    all: 0,
    pending: 0,
    active: 0,
    approved: 0,
    rejected: 0,
    terminated: 0,
    draft: 0,
  });

  readonly loading = signal(false);
  readonly error = signal('');
  readonly notice = signal('');

  readonly statusFilter = signal('ALL');
  readonly searchFilter = signal('');
  readonly categoryFilter = signal(0);
  readonly registeredFrom = signal('');
  readonly registeredTo = signal('');
  readonly statusFrom = signal('');
  readonly statusTo = signal('');
  readonly sortBy = signal('created_on');
  readonly sortDir = signal<'ASC' | 'DESC'>('DESC');
  readonly showAdvancedFilters = signal(false);

  readonly currentPage = signal(1);
  readonly pageSize = signal(15);
  readonly totalItems = signal(0);

  // Broken image tracking
  readonly brokenImages = signal<Record<string, boolean>>({});

  // Detail drawer state
  readonly detailDrawerOpen = signal(false);
  readonly detailLoading = signal(false);
  readonly detailError = signal('');
  readonly detail = signal<AdminBusinessDetail | null>(null);

  // Action confirmation drawer state
  readonly actionDrawerOpen = signal(false);
  readonly actionType = signal<BusinessActionType | null>(null);
  readonly actionTarget = signal<AdminBusinessListItem | AdminBusinessDetail | null>(null);
  readonly actionReason = signal('');
  readonly actionError = signal('');
  readonly submittingAction = signal(false);

  // Lightbox preview state
  readonly lightboxUrl = signal<string | null>(null);
  readonly lightboxTitle = signal('');

  readonly statusTabs = computed<ReadonlyArray<{ value: string; label: string; count: number }>>(() => {
    const c = this.counts();
    return [
      { value: 'ALL', label: 'All Businesses', count: c.all },
      { value: 'PENDING', label: 'Pending Approval', count: c.pending },
      { value: 'ACTIVE', label: 'Approved / Active', count: c.active },
      { value: 'REJECTED', label: 'Rejected', count: c.rejected },
      { value: 'TERMINATED', label: 'Terminated', count: c.terminated },
      { value: 'DRAFT', label: 'Draft', count: c.draft },
    ];
  });

  readonly activeFilterCount = computed<number>(() => {
    let n = 0;
    if (this.categoryFilter() > 0) n++;
    if (this.registeredFrom()) n++;
    if (this.registeredTo()) n++;
    if (this.statusFrom()) n++;
    if (this.statusTo()) n++;
    return n;
  });

  readonly actionRequiresReason = computed<boolean>(() => {
    const type = this.actionType();
    return type === 'reject' || type === 'terminate';
  });

  readonly actionDrawerTitle = computed<string>(() => {
    switch (this.actionType()) {
      case 'approve':
        return 'Approve Business';
      case 'reject':
        return 'Reject Business Application';
      case 'reopen':
        return 'Reopen Business Review';
      case 'terminate':
        return 'Terminate Business';
      case 'reactivate':
        return 'Reactivate Business';
      default:
        return 'Confirm Action';
    }
  });

  readonly actionDrawerDescription = computed<string>(() => {
    switch (this.actionType()) {
      case 'approve':
        return 'Approving this business activates its tenant workspace and allows it to operate on BBG.';
      case 'reject':
        return 'Provide a clear rejection reason so the business owner knows what needs to be corrected.';
      case 'reopen':
        return 'Return this rejected business application back to pending review.';
      case 'terminate':
        return 'Terminating this business immediately suspends its storefront and workspace access while preserving all business records and subscription history.';
      case 'reactivate':
        return 'Reactivating restores active operational status for this approved business and its workspace.';
      default:
        return '';
    }
  });

  async ngOnInit(): Promise<void> {
    await Promise.all([this.loadCategories(), this.loadList()]);
  }

  @HostListener('document:keydown.escape')
  onEscapeKey(): void {
    if (this.lightboxUrl()) {
      this.closeLightbox();
      return;
    }
    if (this.actionDrawerOpen() && !this.submittingAction()) {
      this.closeActionDrawer();
      return;
    }
    if (this.detailDrawerOpen()) {
      this.closeDetailDrawer();
    }
  }

  setViewMode(mode: DashboardViewMode): void {
    this.responsiveView.setViewMode(mode);
  }

  async loadCategories(): Promise<void> {
    try {
      const list = await this.api.listCategories();
      this.categories.set(list);
    } catch {
      // Non-blocking if categories filter fails
    }
  }

  async loadList(): Promise<void> {
    if (this.loading()) return;
    this.loading.set(true);
    this.error.set('');
    try {
      const response = await this.api.listBusinesses({
        status: this.statusFilter(),
        search: this.searchFilter().trim(),
        ...(this.categoryFilter() > 0 ? { category_id: this.categoryFilter() } : {}),
        ...(this.registeredFrom() ? { registered_from: this.registeredFrom() } : {}),
        ...(this.registeredTo() ? { registered_to: this.registeredTo() } : {}),
        ...(this.statusFrom() ? { status_from: this.statusFrom() } : {}),
        ...(this.statusTo() ? { status_to: this.statusTo() } : {}),
        sort_by: this.sortBy(),
        sort_dir: this.sortDir(),
        page: this.currentPage(),
        page_size: this.pageSize(),
      });
      this.items.set(response.items ?? []);
      this.totalItems.set(response.pagination?.total ?? 0);
      if (response.counts) {
        this.counts.set(response.counts);
      }
    } catch (err) {
      this.error.set(err instanceof Error ? err.message : 'Unable to load businesses.');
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

  applyFilters(): void {
    this.currentPage.set(1);
    void this.loadList();
  }

  resetFilters(): void {
    this.statusFilter.set('ALL');
    this.searchFilter.set('');
    this.categoryFilter.set(0);
    this.registeredFrom.set('');
    this.registeredTo.set('');
    this.statusFrom.set('');
    this.statusTo.set('');
    this.sortBy.set('created_on');
    this.sortDir.set('DESC');
    this.currentPage.set(1);
    void this.loadList();
  }

  toggleSort(column: string): void {
    if (this.sortBy() === column) {
      this.sortDir.set(this.sortDir() === 'ASC' ? 'DESC' : 'ASC');
    } else {
      this.sortBy.set(column);
      this.sortDir.set(column === 'business_name' ? 'ASC' : 'DESC');
    }
    this.currentPage.set(1);
    void this.loadList();
  }

  onSortByChange(column: string): void {
    this.sortBy.set(column);
    this.currentPage.set(1);
    void this.loadList();
  }

  toggleSortDirection(): void {
    this.sortDir.set(this.sortDir() === 'ASC' ? 'DESC' : 'ASC');
    this.currentPage.set(1);
    void this.loadList();
  }

  onPageChange(page: number): void {
    this.currentPage.set(page);
    void this.loadList();
  }

  onPageSizeChange(size: number): void {
    this.pageSize.set(size);
    this.currentPage.set(1);
    void this.loadList();
  }

  // Lifecycle permission / eligibility helpers
  canApproveItem(item: { approval_status?: string | null }): boolean {
    return this.canApprove() && (item.approval_status ?? '').toUpperCase() === 'PENDING';
  }

  canRejectItem(item: { approval_status?: string | null }): boolean {
    return this.canApprove() && (item.approval_status ?? '').toUpperCase() === 'PENDING';
  }

  canReopenItem(item: { approval_status?: string | null }): boolean {
    return this.canApprove() && (item.approval_status ?? '').toUpperCase() === 'REJECTED';
  }

  canTerminateItem(item: { approval_status?: string | null; tenant_status?: string | null }): boolean {
    return (
      this.canApprove() &&
      (item.approval_status ?? '').toUpperCase() === 'APPROVED' &&
      (item.tenant_status ?? '').toUpperCase() === 'ACTIVE'
    );
  }

  canReactivateItem(item: { approval_status?: string | null; tenant_status?: string | null }): boolean {
    const tenantStatus = (item.tenant_status ?? '').toUpperCase();
    return (
      this.canApprove() &&
      (item.approval_status ?? '').toUpperCase() === 'APPROVED' &&
      (tenantStatus === 'TERMINATED' || tenantStatus === 'SUSPENDED')
    );
  }

  // Detail drawer
  async openDetailDrawer(item: AdminBusinessListItem): Promise<void> {
    this.detailDrawerOpen.set(true);
    this.detailLoading.set(true);
    this.detailError.set('');
    this.detail.set(null);
    try {
      const full = await this.api.getBusinessDetail(item.business_id);
      this.detail.set(full);
    } catch (err) {
      this.detailError.set(err instanceof Error ? err.message : 'Unable to load business details.');
    } finally {
      this.detailLoading.set(false);
    }
  }

  closeDetailDrawer(): void {
    this.detailDrawerOpen.set(false);
    this.detail.set(null);
    this.detailError.set('');
  }

  // Action confirmation drawer
  openActionDrawer(type: BusinessActionType, target: AdminBusinessListItem | AdminBusinessDetail): void {
    this.actionType.set(type);
    this.actionTarget.set(target);
    this.actionReason.set('');
    this.actionError.set('');
    this.actionDrawerOpen.set(true);
  }

  closeActionDrawer(): void {
    if (this.submittingAction()) return;
    this.actionDrawerOpen.set(false);
    this.actionType.set(null);
    this.actionTarget.set(null);
    this.actionReason.set('');
    this.actionError.set('');
  }

  async confirmAction(): Promise<void> {
    const type = this.actionType();
    const target = this.actionTarget();
    if (!type || !target || this.submittingAction()) return;

    const businessId = 'business_id' in target && target.business_id ? target.business_id : (target as AdminBusinessDetail).id;
    const reason = this.actionReason().trim();
    if ((type === 'reject' || type === 'terminate') && !reason) {
      this.actionError.set(
        type === 'terminate'
          ? 'Please enter a termination reason before continuing.'
          : 'Please enter a rejection reason before continuing.',
      );
      return;
    }

    this.submittingAction.set(true);
    this.actionError.set('');
    this.notice.set('');
    try {
      let successMsg = '';
      if (type === 'approve') {
        await this.api.approveBusiness(businessId, reason || undefined);
        successMsg = `"${target.business_name}" has been approved and activated.`;
      } else if (type === 'reject') {
        await this.api.rejectBusiness(businessId, reason);
        successMsg = `"${target.business_name}" has been rejected.`;
      } else if (type === 'reopen') {
        await this.api.reopenBusiness(businessId, reason || undefined);
        successMsg = `"${target.business_name}" has been reopened for review.`;
      } else if (type === 'terminate') {
        await this.api.terminateBusiness(businessId, reason);
        successMsg = `"${target.business_name}" has been terminated. Its storefront and workspace access are now suspended.`;
      } else if (type === 'reactivate') {
        await this.api.reactivateBusiness(businessId, reason || undefined);
        successMsg = `"${target.business_name}" has been reactivated and is now active again.`;
      }

      this.submittingAction.set(false);
      this.closeActionDrawer();
      this.notice.set(successMsg);
      this.notifications.success(successMsg);

      await this.loadList();
      if (this.detailDrawerOpen() && this.detail()?.id === businessId) {
        const refreshed = await this.api.getBusinessDetail(businessId);
        this.detail.set(refreshed);
      }
    } catch (err) {
      const msg = err instanceof Error ? err.message : 'Unable to complete action.';
      this.actionError.set(msg);
      this.notifications.error(msg);
      this.submittingAction.set(false);
    }
  }

  // Image helpers
  markBrokenImage(url: string | null | undefined): void {
    if (!url) return;
    this.brokenImages.update((prev) => ({ ...prev, [url]: true }));
  }

  isImageBroken(url: string | null | undefined): boolean {
    return Boolean(url && this.brokenImages()[url]);
  }

  openLightbox(url: string | null | undefined, title: string): void {
    if (!url || this.isImageBroken(url)) return;
    this.lightboxUrl.set(url);
    this.lightboxTitle.set(title);
  }

  closeLightbox(): void {
    this.lightboxUrl.set(null);
    this.lightboxTitle.set('');
  }

  initialsOf(name: string | null | undefined): string {
    const clean = (name ?? '').trim();
    if (!clean) return 'B';
    const parts = clean.split(/\s+/).filter(Boolean);
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
  }

  formatDate(value: string | null | undefined): string {
    if (!value) return '—';
    const d = new Date(value.includes('T') ? value : value.replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
  }

  formatDateTime(value: string | null | undefined): string {
    if (!value) return '—';
    const d = new Date(value.includes('T') ? value : value.replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleString('en-IN', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  formatLocation(item: { city?: string | null; state?: string | null; country_code?: string | null }): string {
    const parts = [item.city, item.state].filter((v): v is string => Boolean(v && v.trim()));
    return parts.length ? parts.join(', ') : item.country_code || '—';
  }

  formatAddress(d: AdminBusinessDetail): string {
    const parts = [d.address_line_1, d.address_line_2, d.city, d.state, d.postal_code, d.country_code]
      .filter((v): v is string => Boolean(v && String(v).trim()));
    return parts.length ? parts.join(', ') : 'Not provided';
  }

  formatCurrency(amount: number | string | null | undefined, currency?: string | null): string {
    if (amount === null || amount === undefined || amount === '') return '—';
    const num = Number(amount);
    if (Number.isNaN(num)) return String(amount);
    const code = (currency || 'INR').toUpperCase();
    try {
      return new Intl.NumberFormat('en-IN', { style: 'currency', currency: code }).format(num);
    } catch {
      return `${code} ${num.toFixed(2)}`;
    }
  }

  formatAuditAction(entry: AdminBusinessAuditEntry): string {
    switch ((entry.action_type || '').toUpperCase()) {
      case 'APPROVE':
        return 'Approved business';
      case 'REJECT':
        return 'Rejected application';
      case 'REOPEN':
        return 'Reopened for review';
      case 'TERMINATE':
        return 'Terminated business';
      case 'REACTIVATE':
        return 'Reactivated business';
      default:
        return entry.action_type || 'Status updated';
    }
  }
}
