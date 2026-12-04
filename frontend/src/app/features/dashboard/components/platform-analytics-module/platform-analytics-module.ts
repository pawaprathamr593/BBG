import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  computed,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { Subject, catchError, from, of, switchMap } from 'rxjs';
import { DashboardApiService } from '../../../../core/dashboard/dashboard-api.service';
import { WorkspaceContextService } from '../../../../core/workspace/workspace-context.service';
import { hasWorkspacePermission } from '../../../../core/workspace/workspace-access';
import { AnalyticsToolbarComponent } from '../../../business-workspace/analytics/components/analytics-toolbar/analytics-toolbar.component';
import type {
  AnalyticsExportFormat,
  AnalyticsExportPayload,
  AnalyticsFilterState,
  AnalyticsPeriodPreset,
} from '../../../business-workspace/analytics/models/analytics.models';

type PlatformMetricKey = 'USERS' | 'BUSINESSES' | 'ORDERS' | 'ENQUIRIES';

interface DailyBucket {
  date: string;
  USERS: number;
  BUSINESSES: number;
  ORDERS: number;
  ENQUIRIES: number;
}

interface PlatformAnalyticsDashboardResponse {
  currency: string;
  generated_at: string;
  reporting_period: {
    preset: string;
    date_from: string | null;
    date_to: string | null;
    previous_from: string | null;
    previous_to: string | null;
    inclusive: boolean;
    timezone: string;
  };
  permissions: {
    dashboard: boolean;
    users: boolean;
    businesses: boolean;
    subscriptions: boolean;
    commerce: boolean;
    moderation: boolean;
    export: boolean;
  };
  sections: {
    users: {
      summary: { total_users: number; new_users: number; previous_new_users: number | null };
      by_status: Array<{ status: string; count: number }>;
    } | null;
    businesses: {
      summary: {
        total_businesses: number;
        approved_businesses: number;
        pending_businesses: number;
        rejected_businesses: number;
        new_businesses: number;
        previous_new_businesses: number | null;
      };
      by_category: Array<{ category_name: string; count: number }>;
      top_businesses: Array<{
        id: number;
        business_name: string;
        business_slug: string;
        approval_status: string;
        category_name: string;
        orders_count: number;
        gmv: number;
      }>;
    } | null;
    subscriptions: {
      summary: {
        total_subscriptions: number;
        active_subscriptions: number;
        pending_subscriptions: number;
        approved_proofs: number;
        pending_proofs: number;
      };
      by_plan: Array<{ plan_name: string; count: number }>;
    } | null;
    commerce: {
      summary: {
        total_orders: number;
        total_gmv: number;
        avg_order_value: number;
        previous_gmv: number | null;
        total_enquiries: number;
        total_promotions: number;
      };
      order_lifecycle: {
        total: number;
        stages: Array<{ stage: string; count: number; percent: number }>;
      };
    } | null;
    moderation: {
      summary: { open_reports: number; resolved_reports: number; total_reports: number };
    } | null;
  };
  trends: Array<{ event_date: string; metric: string; value: number }>;
}

interface PlatformKpiCard {
  key: string;
  label: string;
  value: string;
  subtitle: string;
  deltaPercent: number | null;
  drilldownPath?: string;
  drilldownLabel?: string;
}

@Component({
  selector: 'app-platform-analytics-module',
  standalone: true,
  imports: [RouterLink, AnalyticsToolbarComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './platform-analytics-module.html',
  styleUrl: './platform-analytics-module.scss',
})
export class PlatformAnalyticsModule implements OnInit {
  private readonly dashboardApi = inject(DashboardApiService);
  private readonly workspace = inject(WorkspaceContextService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly loadTrigger$ = new Subject<AnalyticsFilterState>();

  readonly loading = signal(true);
  readonly error = signal('');
  readonly exporting = signal<AnalyticsExportFormat | null>(null);
  readonly exportError = signal('');
  readonly data = signal<PlatformAnalyticsDashboardResponse | null>(null);
  readonly hoveredDayIndex = signal<number | null>(null);

  readonly filters = signal<AnalyticsFilterState>({
    period: '30d',
    date_from: '',
    date_to: '',
    order_status: '',
    payment_status: '',
    order_channel: '',
  });

  readonly enabledMetrics = signal<Record<PlatformMetricKey, boolean>>({
    USERS: true,
    BUSINESSES: true,
    ORDERS: true,
    ENQUIRIES: true,
  });

  readonly metricMeta: ReadonlyArray<{ key: PlatformMetricKey; label: string; color: string }> = [
    { key: 'USERS', label: 'New Users', color: '#174d35' },
    { key: 'BUSINESSES', label: 'New Businesses', color: '#218c83' },
    { key: 'ORDERS', label: 'Orders', color: '#d97706' },
    { key: 'ENQUIRIES', label: 'Enquiries', color: '#6366f1' },
  ];

  readonly canViewDashboard = computed(() =>
    hasWorkspacePermission(this.workspace.platformPermissions(), 'PLATFORM', 'report.view'),
  );

  readonly canExport = computed(() => {
    const perms = this.workspace.platformPermissions();
    return (
      this.canViewDashboard() &&
      (this.data()?.permissions.export ?? false) &&
      hasWorkspacePermission(perms, 'PLATFORM', 'report.create')
    );
  });

  constructor() {
    this.loadTrigger$
      .pipe(
        switchMap((f) => {
          this.loading.set(true);
          this.error.set('');
          return from(
            this.dashboardApi.getPlatformAnalyticsDashboard<PlatformAnalyticsDashboardResponse>({
              period: f.period,
              date_from: f.period === 'custom' ? f.date_from : undefined,
              date_to: f.period === 'custom' ? f.date_to : undefined,
            }),
          ).pipe(
            catchError((err: unknown) => {
              this.error.set(err instanceof Error ? err.message : 'Unable to load platform analytics.');
              this.data.set(null);
              return of(null);
            }),
          );
        }),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe((res) => {
        this.loading.set(false);
        if (res) this.data.set(res);
      });
  }

  ngOnInit(): void {
    this.refresh();
  }

  refresh(): void {
    this.loadTrigger$.next({ ...this.filters() });
  }

  setPeriod(preset: AnalyticsPeriodPreset): void {
    this.filters.update((prev) => ({
      ...prev,
      period: preset,
      ...(preset !== 'custom' ? { date_from: '', date_to: '' } : {}),
    }));
    if (preset !== 'custom') this.refresh();
  }

  applyCustomRange(dateFrom: string, dateTo: string): void {
    if (!dateFrom || !dateTo || dateFrom > dateTo) return;
    this.filters.update((prev) => ({ ...prev, period: 'custom', date_from: dateFrom, date_to: dateTo }));
    this.refresh();
  }

  resetFilters(): void {
    this.filters.set({
      period: '30d',
      date_from: '',
      date_to: '',
      order_status: '',
      payment_status: '',
      order_channel: '',
    });
    this.refresh();
  }

  async exportReport(format: AnalyticsExportFormat): Promise<void> {
    if (!this.canExport() || this.exporting()) return;
    this.exporting.set(format);
    this.exportError.set('');
    try {
      const f = this.filters();
      const payload = await this.dashboardApi.exportPlatformAnalytics<AnalyticsExportPayload>(format, {
        period: f.period,
        date_from: f.period === 'custom' ? f.date_from : undefined,
        date_to: f.period === 'custom' ? f.date_to : undefined,
      });
      const binary = atob(payload.content_base64);
      const bytes = new Uint8Array(binary.length);
      for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
      const blob = new Blob([bytes], { type: payload.mime_type });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = payload.filename;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } catch (err: unknown) {
      this.exportError.set(err instanceof Error ? err.message : 'Unable to export platform analytics.');
    } finally {
      this.exporting.set(null);
    }
  }

  readonly kpiCards = computed<PlatformKpiCard[]>(() => {
    const d = this.data();
    if (!d) return [];
    const perms = this.workspace.platformPermissions();
    const has = (p: string) => hasWorkspacePermission(perms, 'PLATFORM', p);
    const delta = (curr: number, prev: number | null | undefined): number | null => {
      if (prev === null || prev === undefined || prev <= 0) return null;
      return Math.round(((curr - prev) / prev) * 100);
    };

    const cards: PlatformKpiCard[] = [];
    const users = d.sections.users;
    if (d.permissions.users && users) {
      cards.push({
        key: 'users',
        label: 'Platform Users',
        value: this.formatNumber(users.summary.total_users),
        subtitle: `${this.formatNumber(users.summary.new_users)} new in period`,
        deltaPercent: delta(users.summary.new_users, users.summary.previous_new_users),
        drilldownPath: has('user.view') ? '/dashboard/platform-users' : undefined,
        drilldownLabel: 'Manage users',
      });
    }

    const biz = d.sections.businesses;
    if (d.permissions.businesses && biz) {
      cards.push({
        key: 'businesses',
        label: 'Businesses',
        value: this.formatNumber(biz.summary.total_businesses),
        subtitle: `${this.formatNumber(biz.summary.pending_businesses)} pending approval`,
        deltaPercent: delta(biz.summary.new_businesses, biz.summary.previous_new_businesses),
        drilldownPath: has('business.view') ? '/dashboard/business-approval' : undefined,
        drilldownLabel: 'Review queue',
      });
    }

    const subs = d.sections.subscriptions;
    if (d.permissions.subscriptions && subs) {
      cards.push({
        key: 'subscriptions',
        label: 'Active Subscriptions',
        value: this.formatNumber(subs.summary.active_subscriptions),
        subtitle: `${this.formatNumber(subs.summary.pending_proofs)} pending • ${this.formatNumber(subs.summary.approved_proofs)} approved proofs`,
        deltaPercent: null,
        drilldownPath: has('subscription.approve') ? '/dashboard/subscription-approval' : undefined,
        drilldownLabel: 'Subscriptions',
      });
    }

    const comm = d.sections.commerce;
    if (d.permissions.commerce && comm) {
      cards.push({
        key: 'gmv',
        label: 'Platform Order GMV',
        value: this.formatCurrency(comm.summary.total_gmv, d.currency),
        subtitle: `${this.formatNumber(comm.summary.total_orders)} counted orders`,
        deltaPercent: delta(comm.summary.total_gmv, comm.summary.previous_gmv),
      });
      cards.push({
        key: 'enquiries',
        label: 'Customer Enquiries',
        value: this.formatNumber(comm.summary.total_enquiries),
        subtitle: `${this.formatNumber(comm.summary.total_promotions)} active promotions`,
        deltaPercent: null,
      });
    }

    const mod = d.sections.moderation;
    if (d.permissions.moderation && mod) {
      cards.push({
        key: 'moderation',
        label: 'Open Content Reports',
        value: this.formatNumber(mod.summary.open_reports),
        subtitle: `${this.formatNumber(mod.summary.resolved_reports)} resolved`,
        deltaPercent: null,
        drilldownPath: has('admin.view') ? '/dashboard/moderation' : undefined,
        drilldownLabel: 'Moderation',
      });
    }

    return cards;
  });

  readonly dailyBuckets = computed<DailyBucket[]>(() => {
    const map = new Map<string, DailyBucket>();
    for (const pt of this.data()?.trends ?? []) {
      const date = String(pt.event_date ?? '').trim();
      const metric = String(pt.metric ?? '').toUpperCase() as PlatformMetricKey;
      const value = Number(pt.value ?? 0) || 0;
      if (!date) continue;
      let bucket = map.get(date);
      if (!bucket) {
        bucket = { date, USERS: 0, BUSINESSES: 0, ORDERS: 0, ENQUIRIES: 0 };
        map.set(date, bucket);
      }
      if (metric in bucket) bucket[metric] += value;
    }
    return Array.from(map.values()).sort((a, b) => a.date.localeCompare(b.date));
  });

  readonly chartModel = computed(() => {
    const buckets = this.dailyBuckets();
    if (!buckets.length) {
      return {
        width: 860,
        height: 230,
        plotBottom: 196,
        yTicks: [] as Array<{ y: number; value: number }>,
        xTicks: [] as Array<{ x: number; label: string }>,
        series: [] as Array<{
          key: PlatformMetricKey;
          label: string;
          color: string;
          path: string;
          dots: Array<{ x: number; y: number; value: number; date: string; index: number }>;
        }>,
      };
    }

    const width = 860;
    const height = 230;
    const padLeft = 40;
    const padRight = 16;
    const padTop = 14;
    const padBottom = 34;
    const plotWidth = width - padLeft - padRight;
    const plotHeight = height - padTop - padBottom;
    const plotBottom = height - padBottom;

    const enabled = this.enabledMetrics();
    const active = this.metricMeta.filter((m) => enabled[m.key]);

    let rawMax = 1;
    for (const b of buckets) {
      for (const m of active) {
        if (b[m.key] > rawMax) rawMax = b[m.key];
      }
    }
    const maxVal = Math.max(4, Math.ceil(rawMax / 4) * 4);
    const yTicks = [0, 0.25, 0.5, 0.75, 1].map((r) => ({
      y: plotBottom - r * plotHeight,
      value: Math.round(r * maxVal),
    }));

    const stepX = buckets.length > 1 ? plotWidth / (buckets.length - 1) : 0;
    const xPos = (i: number) => (buckets.length > 1 ? padLeft + i * stepX : padLeft + plotWidth / 2);

    const maxLabels = Math.min(6, buckets.length);
    const xTickIndices = new Set<number>();
    if (buckets.length <= maxLabels) {
      for (let i = 0; i < buckets.length; i++) xTickIndices.add(i);
    } else {
      for (let k = 0; k < maxLabels; k++) {
        xTickIndices.add(Math.round((k * (buckets.length - 1)) / (maxLabels - 1)));
      }
    }
    const xTicks = Array.from(xTickIndices)
      .sort((a, b) => a - b)
      .map((i) => ({ x: xPos(i), label: buckets[i].date.slice(5) }));

    const series = active.map((m) => {
      const dots = buckets.map((b, i) => ({
        x: xPos(i),
        y: plotBottom - (b[m.key] / maxVal) * plotHeight,
        value: b[m.key],
        date: b.date,
        index: i,
      }));
      const path = dots
        .map((d, i) => `${i === 0 ? 'M' : 'L'} ${d.x.toFixed(1)} ${d.y.toFixed(1)}`)
        .join(' ');
      return { key: m.key, label: m.label, color: m.color, path, dots };
    });

    return { width, height, plotBottom, yTicks, xTicks, series };
  });

  readonly hoveredBucket = computed(() => {
    const idx = this.hoveredDayIndex();
    const buckets = this.dailyBuckets();
    if (idx === null || idx < 0 || idx >= buckets.length) return null;
    return buckets[idx];
  });

  toggleMetric(key: PlatformMetricKey): void {
    this.enabledMetrics.update((prev) => ({ ...prev, [key]: !prev[key] }));
  }

  barPercent(value: number, max: number): number {
    if (max <= 0 || value <= 0) return 0;
    return Math.min(100, Math.round((value / max) * 100));
  }

  formatNumber(value: number): string {
    return new Intl.NumberFormat('en-IN').format(value);
  }

  formatCurrency(value: number, currency = 'INR'): string {
    try {
      return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
      }).format(value);
    } catch {
      return `${currency} ${value.toFixed(2)}`;
    }
  }
}
