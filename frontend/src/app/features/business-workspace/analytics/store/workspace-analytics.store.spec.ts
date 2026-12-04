import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import { signal } from '@angular/core';
import { WorkspaceContextService } from '../../../../core/workspace/workspace-context.service';
import type { DashboardPermission } from '../../../../core/dashboard/dashboard-api.service';
import { WorkspaceAnalyticsService } from '../services/workspace-analytics.service';
import { WorkspaceAnalyticsStore } from './workspace-analytics.store';
import type { WorkspaceAnalyticsResponse } from '../models/analytics.models';

const makeResponse = (tenantId: number, canExport: boolean): WorkspaceAnalyticsResponse => ({
  tenant_id: tenantId,
  business_name: `Tenant ${tenantId}`,
  currency: 'INR',
  date_from: '2026-11-01',
  date_to: '2026-11-30',
  generated_at: '2026-12-03T07:00:00Z',
  reporting_period: {
    preset: '30d',
    date_from: '2026-11-01',
    date_to: '2026-11-30',
    previous_from: '2026-10-02',
    previous_to: '2026-10-31',
    inclusive: true,
    timezone: 'Asia/Kolkata',
  },
  permissions: {
    dashboard: true,
    sales: true,
    financial: false,
    expenses: false,
    customers: false,
    products: false,
    operations: true,
    enquiries: false,
    engagement: false,
    promotions: false,
    export: canExport,
  },
  sections: {
    sales: {
      summary: { total_orders: 5, total_sales: 1200, avg_order_value: 240, total_discount: 0, total_tax: 0 },
      previous_summary: null,
      daily_trend: [],
      by_channel: [],
      top_products: [],
      by_category: [],
    },
    financial: null,
    customers: null,
    products: null,
    operations: null,
    engagement: null,
  },
  section_errors: {},
});

describe('WorkspaceAnalyticsStore', () => {
  const permsSignal = signal<DashboardPermission[]>([
    { permission_code: 'report.view', module_code: 'REPORT', scope_type: 'TENANT', role_code: 'BUSINESS_MANAGER' },
    { permission_code: 'order.view', module_code: 'ORDER', scope_type: 'TENANT', role_code: 'BUSINESS_MANAGER' },
  ]);

  const mockService = {
    loadAnalytics: vi.fn((tenantId: number) => of(makeResponse(tenantId, false))),
    exportReport: vi.fn(),
  };

  beforeEach(() => {
    permsSignal.set([
      { permission_code: 'report.view', module_code: 'REPORT', scope_type: 'TENANT', role_code: 'BUSINESS_MANAGER' },
      { permission_code: 'order.view', module_code: 'ORDER', scope_type: 'TENANT', role_code: 'BUSINESS_MANAGER' },
    ]);
    mockService.loadAnalytics.mockClear();

    TestBed.configureTestingModule({
      providers: [
        WorkspaceAnalyticsStore,
        { provide: WorkspaceAnalyticsService, useValue: mockService },
        {
          provide: WorkspaceContextService,
          useValue: {
            permissions: permsSignal,
            loading: signal(false),
          },
        },
      ],
    });
  });

  it('enforces report.view and separate report.create export permission', () => {
    const store = TestBed.inject(WorkspaceAnalyticsStore);
    store.setTenant(10);

    expect(store.canViewDashboard()).toBe(true);
    expect(store.canExport()).toBe(false);

    // Removing report.view denies dashboard access immediately
    permsSignal.set([]);
    expect(store.canViewDashboard()).toBe(false);
  });

  it('rejects invalid custom date range where start > end', () => {
    const store = TestBed.inject(WorkspaceAnalyticsStore);
    store.setTenant(10);
    mockService.loadAnalytics.mockClear();

    const err = store.applyCustomRange('2026-12-10', '2026-12-01');
    expect(err).toBe('Start date cannot be after end date.');
    expect(mockService.loadAnalytics).not.toHaveBeenCalled();
  });

  it('clears previous tenant data immediately when switching tenants', () => {
    const store = TestBed.inject(WorkspaceAnalyticsStore);
    store.setTenant(10);
    expect(store.data()?.tenant_id).toBe(10);

    store.setTenant(22);
    expect(store.activeTenantId()).toBe(22);
    expect(store.data()?.tenant_id).toBe(22);
  });
});
