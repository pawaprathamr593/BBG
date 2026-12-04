import { DestroyRef, Injectable, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Subject, catchError, of, switchMap } from 'rxjs';
import { WorkspaceContextService } from '../../../../core/workspace/workspace-context.service';
import { hasWorkspacePermission } from '../../../../core/workspace/workspace-access';
import type {
  AnalyticsExportFormat,
  AnalyticsFilterState,
  AnalyticsPeriodPreset,
  WorkspaceAnalyticsResponse,
} from '../models/analytics.models';
import { WorkspaceAnalyticsService } from '../services/workspace-analytics.service';

const defaultFilters = (): AnalyticsFilterState => ({
  period: '30d',
  date_from: '',
  date_to: '',
  order_status: '',
  payment_status: '',
  order_channel: '',
});

@Injectable()
export class WorkspaceAnalyticsStore {
  private readonly service = inject(WorkspaceAnalyticsService);
  private readonly workspace = inject(WorkspaceContextService);
  private readonly destroyRef = inject(DestroyRef);

  private readonly loadTrigger$ = new Subject<{ tenantId: number; filters: AnalyticsFilterState }>();

  readonly activeTenantId = signal<number | null>(null);
  readonly filters = signal<AnalyticsFilterState>(defaultFilters());
  readonly loading = signal(false);
  readonly error = signal('');
  readonly exporting = signal<AnalyticsExportFormat | null>(null);
  readonly exportError = signal('');
  readonly data = signal<WorkspaceAnalyticsResponse | null>(null);

  /**
   * Fail-closed permission evaluation combining frontend tenant permissions
   * with verified backend permission flags.
   */
  readonly canViewDashboard = computed(() => {
    const perms = this.workspace.permissions();
    return (
      !this.workspace.loading() &&
      hasWorkspacePermission(perms, 'TENANT', 'report.view') &&
      (this.data()?.permissions.dashboard ?? true)
    );
  });

  readonly canExport = computed(() => {
    const perms = this.workspace.permissions();
    const backendExport = this.data()?.permissions.export ?? false;
    return (
      this.canViewDashboard() &&
      backendExport &&
      hasWorkspacePermission(perms, 'TENANT', 'report.create')
    );
  });

  readonly hasAnySection = computed(() => {
    const p = this.data()?.permissions;
    if (!p) return false;
    return Boolean(p.sales || p.financial || p.customers || p.products || p.operations || p.engagement);
  });

  constructor() {
    this.loadTrigger$
      .pipe(
        switchMap(({ tenantId, filters }) => {
          this.loading.set(true);
          this.error.set('');
          return this.service.loadAnalytics(tenantId, filters).pipe(
            catchError((err: unknown) => {
              const message =
                err instanceof Error && err.message
                  ? err.message
                  : 'Unable to load workspace analytics.';
              this.error.set(message);
              this.data.set(null);
              return of(null);
            }),
          );
        }),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe((res) => {
        this.loading.set(false);
        if (res && Number(res.tenant_id) === Number(this.activeTenantId())) {
          this.data.set(res);
        }
      });
  }

  setTenant(tenantId: number): void {
    if (this.activeTenantId() !== tenantId) {
      // Clear previous tenant data immediately so no cross-tenant state leaks
      this.data.set(null);
      this.error.set('');
      this.exportError.set('');
      this.activeTenantId.set(tenantId);
    }
    this.refresh();
  }

  setPeriod(preset: AnalyticsPeriodPreset): void {
    this.filters.update((prev) => ({
      ...prev,
      period: preset,
      ...(preset !== 'custom' ? { date_from: '', date_to: '' } : {}),
    }));
    if (preset !== 'custom') {
      this.refresh();
    }
  }

  applyCustomRange(dateFrom: string, dateTo: string): string | null {
    if (!dateFrom || !dateTo) {
      return 'Select both start and end dates.';
    }
    if (dateFrom > dateTo) {
      return 'Start date cannot be after end date.';
    }
    this.filters.update((prev) => ({
      ...prev,
      period: 'custom',
      date_from: dateFrom,
      date_to: dateTo,
    }));
    this.refresh();
    return null;
  }

  updateSubFilter(key: 'order_status' | 'payment_status' | 'order_channel', value: string): void {
    this.filters.update((prev) => ({ ...prev, [key]: value }));
    this.refresh();
  }

  resetFilters(): void {
    this.filters.set(defaultFilters());
    this.refresh();
  }

  refresh(): void {
    const tenantId = this.activeTenantId();
    if (!tenantId) return;
    this.loadTrigger$.next({ tenantId, filters: { ...this.filters() } });
  }

  async export(format: AnalyticsExportFormat): Promise<void> {
    const tenantId = this.activeTenantId();
    if (!tenantId || !this.canExport() || this.exporting()) return;
    this.exporting.set(format);
    this.exportError.set('');
    try {
      await this.service.exportReport(tenantId, format, this.filters());
    } catch (err: unknown) {
      this.exportError.set(err instanceof Error ? err.message : 'Unable to export analytics.');
    } finally {
      this.exporting.set(null);
    }
  }
}
