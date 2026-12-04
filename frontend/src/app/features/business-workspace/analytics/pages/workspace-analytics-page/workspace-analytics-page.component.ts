import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  input,
  signal,
} from '@angular/core';
import { RouterLink } from '@angular/router';
import { WorkspaceContextService } from '../../../../../core/workspace/workspace-context.service';
import { hasWorkspacePermission } from '../../../../../core/workspace/workspace-access';
import { AnalyticsToolbarComponent } from '../../components/analytics-toolbar/analytics-toolbar.component';
import { WorkspaceAnalyticsStore } from '../../store/workspace-analytics.store';

type EngagementSeriesKey =
  | 'product_views'
  | 'promotion_views'
  | 'enquiries'
  | 'product_reviews'
  | 'whatsapp_initiations';

interface KpiCard {
  key: string;
  label: string;
  value: string;
  subtitle: string;
  deltaPercent: number | null;
  drilldownPath?: string;
  drilldownLabel?: string;
}

interface DonutSlice {
  key: string;
  label: string;
  value: number;
  percent: number;
  color: string;
  dashArray: string;
  dashOffset: number;
}

@Component({
  selector: 'app-workspace-analytics-page',
  standalone: true,
  imports: [RouterLink, AnalyticsToolbarComponent],
  providers: [WorkspaceAnalyticsStore],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './workspace-analytics-page.component.html',
  styleUrl: './workspace-analytics-page.component.scss',
})
export class WorkspaceAnalyticsPageComponent {
  readonly store = inject(WorkspaceAnalyticsStore);
  private readonly workspace = inject(WorkspaceContextService);

  readonly tenantId = input.required<number>();
  readonly hoveredEngIndex = signal<number | null>(null);
  readonly hoveredSalesIndex = signal<number | null>(null);

  readonly enabledEngagementSeries = signal<Record<EngagementSeriesKey, boolean>>({
    product_views: true,
    promotion_views: true,
    enquiries: true,
    whatsapp_initiations: true,
    product_reviews: true,
  });

  readonly engagementSeriesMeta: ReadonlyArray<{
    key: EngagementSeriesKey;
    label: string;
    color: string;
  }> = [
    { key: 'product_views', label: 'Product Views', color: '#174d35' },
    { key: 'promotion_views', label: 'Promotion Views', color: '#218c83' },
    { key: 'enquiries', label: 'Enquiries', color: '#d97706' },
    { key: 'whatsapp_initiations', label: 'WhatsApp', color: '#16a34a' },
    { key: 'product_reviews', label: 'Reviews', color: '#6366f1' },
  ];

  private readonly palette = ['#174d35', '#218c83', '#d97706', '#6366f1', '#b91c1c', '#6b7a71'];

  constructor() {
    effect(() => {
      const id = this.tenantId();
      if (id > 0) {
        this.store.setTenant(id);
      }
    });
  }

  readonly kpiCards = computed<KpiCard[]>(() => {
    const data = this.store.data();
    if (!data) return [];
    const perms = this.workspace.permissions();
    const canDrill = (perm: string) => hasWorkspacePermission(perms, 'TENANT', perm);
    const currency = data.currency || 'INR';
    const cards: KpiCard[] = [];

    const delta = (curr: number, prev: number | null | undefined): number | null => {
      if (prev === null || prev === undefined || prev <= 0) return null;
      return Math.round(((curr - prev) / prev) * 100);
    };

    const sales = data.sections.sales;
    if (data.permissions.sales && sales) {
      cards.push({
        key: 'total_sales',
        label: 'Total Sales',
        value: this.formatCurrency(sales.summary.total_sales, currency),
        subtitle: `${this.formatNumber(sales.summary.total_orders)} counted orders`,
        deltaPercent: delta(sales.summary.total_sales, sales.previous_summary?.total_sales),
        drilldownPath: canDrill('order.view') ? '/dashboard/orders' : undefined,
        drilldownLabel: 'View orders',
      });
      cards.push({
        key: 'avg_order_value',
        label: 'Average Order Value',
        value: this.formatCurrency(sales.summary.avg_order_value, currency),
        subtitle: 'Excludes drafts & cancelled',
        deltaPercent: delta(sales.summary.avg_order_value, sales.previous_summary?.avg_order_value),
      });
    }

    const fin = data.sections.financial;
    if (data.permissions.financial && fin) {
      cards.push({
        key: 'payments_received',
        label: 'Payments Received',
        value: this.formatCurrency(fin.summary.payments_received, currency),
        subtitle: `${this.formatNumber(fin.summary.received_count)} confirmed payments`,
        deltaPercent: delta(fin.summary.payments_received, fin.summary.previous_payments_received),
        drilldownPath: canDrill('payment.view') ? '/dashboard/payments' : undefined,
        drilldownLabel: 'View payments',
      });
      cards.push({
        key: 'pending_payments',
        label: 'Pending Payments',
        value: this.formatCurrency(fin.summary.pending_payments, currency),
        subtitle: `${this.formatNumber(fin.summary.pending_count)} awaiting settlement`,
        deltaPercent: null,
      });
      if (data.permissions.expenses && fin.summary.total_expenses !== null) {
        cards.push({
          key: 'total_expenses',
          label: 'Recorded Expenses',
          value: this.formatCurrency(fin.summary.total_expenses, currency),
          subtitle: `${this.formatNumber(fin.summary.expenses_count ?? 0)} expense entries`,
          deltaPercent: null,
        });
      }
    }

    const cust = data.sections.customers;
    if (data.permissions.customers && cust) {
      cards.push({
        key: 'new_customers',
        label: 'New Customers',
        value: this.formatNumber(cust.summary.new_customers),
        subtitle: `${this.formatNumber(cust.summary.total_customers)} total • ${this.formatNumber(cust.summary.returning_customers)} returning`,
        deltaPercent: delta(cust.summary.new_customers, cust.summary.previous_new_customers),
        drilldownPath: canDrill('customer.view') ? '/dashboard/customers' : undefined,
        drilldownLabel: 'View customers',
      });
    }

    const prod = data.sections.products;
    if (data.permissions.products && prod) {
      cards.push({
        key: 'active_products',
        label: 'Active Products',
        value: this.formatNumber(prod.summary.active_products),
        subtitle: `${this.formatNumber(prod.summary.published_products)} published of ${this.formatNumber(prod.summary.total_products)}`,
        deltaPercent: null,
        drilldownPath: canDrill('catalogue.view') ? '/dashboard/catalogue' : undefined,
        drilldownLabel: 'View catalogue',
      });
    }

    const ops = data.sections.operations;
    if (data.permissions.operations && ops?.enquiry_funnel) {
      cards.push({
        key: 'pending_enquiries',
        label: 'Pending Enquiries',
        value: this.formatNumber(ops.enquiry_funnel.pending),
        subtitle: `${ops.enquiry_funnel.response_rate}% response rate`,
        deltaPercent: null,
        drilldownPath: canDrill('enquiry.view') ? '/dashboard/enquiries' : undefined,
        drilldownLabel: 'Open inbox',
      });
    }

    const eng = data.sections.engagement;
    if (data.permissions.engagement && eng) {
      cards.push({
        key: 'product_views',
        label: 'Product Views',
        value: this.formatNumber(eng.metrics.product_views?.total ?? 0),
        subtitle: `${this.formatNumber(eng.metrics.whatsapp_initiations?.total ?? 0)} WhatsApp clicks`,
        deltaPercent: delta(
          eng.metrics.product_views?.total ?? 0,
          eng.previous_metrics?.product_views?.total,
        ),
        drilldownPath: canDrill('promotion.view') ? '/dashboard/promotions' : undefined,
        drilldownLabel: 'View promotions',
      });
    }

    return cards;
  });

  // Sales trend SVG geometry
  readonly salesTrendGeometry = computed(() => {
    const pts = this.store.data()?.sections.sales?.daily_trend ?? [];
    if (!pts.length) return { line: '', area: '', maxVal: 0, points: [] as Array<{ x: number; y: number; date: string; sales: number; orders: number }> };
    const w = 680;
    const h = 210;
    const padX = 16;
    const padY = 18;
    const maxVal = Math.max(1, ...pts.map((p) => p.sales_amount));
    const stepX = pts.length > 1 ? (w - padX * 2) / (pts.length - 1) : 0;
    const mapped = pts.map((p, idx) => {
      const x = pts.length > 1 ? padX + idx * stepX : w / 2;
      const y = h - padY - (p.sales_amount / maxVal) * (h - padY * 2);
      return { x, y, date: p.date, sales: p.sales_amount, orders: p.orders_count };
    });
    const line = mapped.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ');
    const area =
      mapped.length > 1
        ? `${line} L ${mapped[mapped.length - 1].x.toFixed(1)} ${(h - padY).toFixed(1)} L ${mapped[0].x.toFixed(1)} ${(h - padY).toFixed(1)} Z`
        : '';
    return { line, area, maxVal, points: mapped };
  });

  // Customer growth SVG geometry
  readonly customerGrowthGeometry = computed(() => {
    const pts = this.store.data()?.sections.customers?.growth_series ?? [];
    if (!pts.length) return { line: '', maxVal: 0, points: [] as Array<{ x: number; y: number; date: string; count: number }> };
    const w = 680;
    const h = 180;
    const padX = 16;
    const padY = 16;
    const maxVal = Math.max(1, ...pts.map((p) => p.new_customers));
    const stepX = pts.length > 1 ? (w - padX * 2) / (pts.length - 1) : 0;
    const mapped = pts.map((p, idx) => {
      const x = pts.length > 1 ? padX + idx * stepX : w / 2;
      const y = h - padY - (p.new_customers / maxVal) * (h - padY * 2);
      return { x, y, date: p.date, count: p.new_customers };
    });
    const line = mapped.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ');
    return { line, maxVal, points: mapped };
  });

  // Payment method donut
  readonly paymentMethodSlices = computed<DonutSlice[]>(() => {
    const methods = this.store.data()?.sections.financial?.by_method ?? [];
    const total = methods.reduce((sum, m) => sum + m.amount, 0);
    if (total <= 0) return [];
    const circumference = 2 * Math.PI * 52;
    let offset = 0;
    return methods.map((m, idx) => {
      const ratio = m.amount / total;
      const segLen = ratio * circumference;
      const slice: DonutSlice = {
        key: m.method,
        label: m.method,
        value: m.amount,
        percent: Math.round(ratio * 100),
        color: this.palette[idx % this.palette.length],
        dashArray: `${segLen.toFixed(2)} ${(circumference - segLen).toFixed(2)}`,
        dashOffset: -offset,
      };
      offset += segLen;
      return slice;
    });
  });

  // Engagement multi-series paths
  readonly engagementChart = computed(() => {
    const series = this.store.data()?.sections.engagement?.time_series ?? [];
    if (!series.length) return { maxVal: 0, paths: [] as Array<{ key: EngagementSeriesKey; color: string; path: string }> };
    const enabled = this.enabledEngagementSeries();
    const activeKeys = this.engagementSeriesMeta.filter((s) => enabled[s.key]);
    const w = 680;
    const h = 210;
    const padX = 16;
    const padY = 16;
    let maxVal = 1;
    for (const pt of series) {
      for (const s of activeKeys) {
        const v = Number(pt[s.key] ?? 0);
        if (v > maxVal) maxVal = v;
      }
    }
    const stepX = series.length > 1 ? (w - padX * 2) / (series.length - 1) : 0;
    const paths = activeKeys.map((s) => {
      const d = series
        .map((pt, i) => {
          const x = series.length > 1 ? padX + i * stepX : w / 2;
          const y = h - padY - (Number(pt[s.key] ?? 0) / maxVal) * (h - padY * 2);
          return `${i === 0 ? 'M' : 'L'} ${x.toFixed(1)} ${y.toFixed(1)}`;
        })
        .join(' ');
      return { key: s.key, color: s.color, path: d };
    });
    return { maxVal, paths };
  });

  toggleEngagementSeries(key: EngagementSeriesKey): void {
    this.enabledEngagementSeries.update((prev) => ({ ...prev, [key]: !prev[key] }));
  }

  barPercent(value: number, max: number): number {
    if (max <= 0 || value <= 0) return 0;
    return Math.min(100, Math.round((value / max) * 100));
  }

  maxOf(values: number[]): number {
    return Math.max(1, ...values);
  }

  formatNumber(val: number): string {
    return new Intl.NumberFormat('en-IN').format(val);
  }

  formatCurrency(val: number, currency = 'INR'): string {
    try {
      return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
      }).format(val);
    } catch {
      return `${currency} ${val.toFixed(2)}`;
    }
  }
}
