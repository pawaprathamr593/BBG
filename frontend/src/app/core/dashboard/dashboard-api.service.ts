import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { API_BASE_URL } from '../config/api-base-url';

export interface DashboardPermission {
  role_code: string;
  scope_type: 'PLATFORM' | 'TENANT' | 'GLOBAL' | string;
  permission_code: string | null;
  module_code: string | null;
}

export interface DashboardTenant {
  id: number;
  tenant_code: string;
  tenant_name: string;
  tenant_type: string;
  tenant_status: string;
  membership_status: string;
  joined_on?: string | null;
  role_codes: string | null;
  active_entitlements: string | null;
  profile_business_name?: string | null;
  logo_path?: string | null;
  business_email?: string | null;
  business_phone?: string | null;
  city?: string | null;
  state?: string | null;
  approval_status?: string | null;
  publication_status?: string | null;
}

export interface AnalyticsMetricPair {
  total: number;
  unique: number;
}

export interface AnalyticsMetricsMap {
  enquiries: AnalyticsMetricPair;
  product_reviews: AnalyticsMetricPair;
  whatsapp_initiations: AnalyticsMetricPair;
  promotion_comments: AnalyticsMetricPair;
  promotion_reactions: AnalyticsMetricPair;
  product_views: AnalyticsMetricPair;
  promotion_views: AnalyticsMetricPair;
}

export interface AnalyticsTimeSeriesPoint {
  date: string;
  product_views: number;
  promotion_views: number;
  enquiries: number;
  product_reviews: number;
  whatsapp_initiations: number;
}

export interface AnalyticsTopProduct {
  id: number;
  product_name: string;
  views_count: number;
  enquiries_count: number;
  reviews_count: number;
}

export interface AnalyticsTopPromotion {
  id: number;
  post_title: string;
  views_count: number;
  comments_count: number;
  reactions_count: number;
}

export interface AnalyticsActivityItem {
  event_type: 'ENQUIRY' | 'WHATSAPP' | 'REVIEW' | 'COMMENT' | 'REACTION' | string;
  title: string;
  occurred_on: string;
}

export interface BusinessEngagementAnalytics {
  tenant_id: number;
  date_from: string | null;
  date_to: string | null;
  metrics: AnalyticsMetricsMap;
  previous_metrics: AnalyticsMetricsMap | null;
  enquiry_breakdown: {
    PENDING: number;
    RESPONDED: number;
    CLOSED: number;
  };
  time_series: AnalyticsTimeSeriesPoint[];
  top_products: AnalyticsTopProduct[];
  top_promotions: AnalyticsTopPromotion[];
  recent_activity: AnalyticsActivityItem[];
}

export interface DashboardApiResponse<T> {
  status: 'SUCCESS' | 'FAILED' | 'EXCEPTION';
  msgArr: string[];
  data: T | [];
}

@Injectable({ providedIn: 'root' })
export class DashboardApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = inject(API_BASE_URL);

  async getPermissions(tenantId = 0): Promise<DashboardPermission[]> {
    const response = await firstValueFrom(
      this.http.post<
        DashboardApiResponse<{ tenant_id: number | null; permissions: DashboardPermission[] }>
      >(`${this.apiBaseUrl}/api/v1/auth/permissions`, {
        authParam: { actionType: 'getPermissions', actionData: { tenant_id: tenantId } },
      }),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to load access permissions.');
    }
    return response.data.permissions ?? [];
  }

  async getMyTenants(): Promise<DashboardTenant[]> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<{ items: DashboardTenant[] }>>(
        `${this.apiBaseUrl}/api/v1/tenants/mine/list`,
        { tenantParam: { actionType: 'listMyTenants', actionData: { page: 1, page_size: 50 } } },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to load your business workspaces.');
    }
    return (response.data.items ?? [])
      .map((tenant) => ({
        ...tenant,
        id: Number(tenant.id),
        tenant_name: String(tenant.tenant_name ?? '').trim(),
      }))
      .filter((tenant) => Number.isInteger(tenant.id) && tenant.id > 0);
  }

  async getConsumerSummary(): Promise<Record<string, number>> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<Record<string, number>>>(
        `${this.apiBaseUrl}/api/v1/dashboard/consumer/summary`,
        { dashboardParam: { actionData: {} } },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Consumer summary is unavailable.');
    }
    return response.data;
  }

  async getTenantSummary(tenantId: number): Promise<Record<string, string | number | null>> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<Record<string, string | number | null>>>(
        `${this.apiBaseUrl}/api/v1/dashboard/entrepreneur/summary`,
        { dashboardParam: { actionData: { tenant_id: tenantId } } },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(
        response.msgArr?.join(' ') || 'Business summary is unavailable for this workspace.',
      );
    }
    return response.data;
  }

  async getBusinessAnalytics<T = BusinessEngagementAnalytics>(
    tenantId: number,
    options?: {
      period?: string;
      date_from?: string;
      date_to?: string;
      order_status?: string;
      payment_status?: string;
      order_channel?: string;
    },
  ): Promise<T> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<T>>(
        `${this.apiBaseUrl}/api/v1/dashboard/business/analytics`,
        {
          dashboardParam: {
            actionData: {
              tenant_id: tenantId,
              ...(options?.period ? { period: options.period } : {}),
              ...(options?.date_from ? { date_from: options.date_from } : {}),
              ...(options?.date_to ? { date_to: options.date_to } : {}),
              ...(options?.order_status ? { order_status: options.order_status } : {}),
              ...(options?.payment_status ? { payment_status: options.payment_status } : {}),
              ...(options?.order_channel ? { order_channel: options.order_channel } : {}),
            },
          },
        },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(
        response.msgArr?.join(' ') || 'Business analytics are unavailable for this workspace.',
      );
    }
    return response.data;
  }

  async exportBusinessAnalytics<T>(
    tenantId: number,
    format: 'pdf' | 'xlsx' | 'csv',
    options?: {
      period?: string;
      date_from?: string;
      date_to?: string;
      order_status?: string;
      payment_status?: string;
      order_channel?: string;
    },
  ): Promise<T> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<T>>(
        `${this.apiBaseUrl}/api/v1/dashboard/business/analytics/export`,
        {
          dashboardParam: {
            actionData: {
              tenant_id: tenantId,
              format,
              ...(options?.period ? { period: options.period } : {}),
              ...(options?.date_from ? { date_from: options.date_from } : {}),
              ...(options?.date_to ? { date_to: options.date_to } : {}),
              ...(options?.order_status ? { order_status: options.order_status } : {}),
              ...(options?.payment_status ? { payment_status: options.payment_status } : {}),
              ...(options?.order_channel ? { order_channel: options.order_channel } : {}),
            },
          },
        },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to export analytics report.');
    }
    return response.data;
  }

  async getPlatformSummary(): Promise<Record<string, number>> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<Record<string, number>>>(
        `${this.apiBaseUrl}/api/v1/admin/analytics/summary`,
        { adminParam: { actionType: 'getAdminAnalyticsSummary', actionData: {} } },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Platform analytics summary is unavailable.');
    }
    return response.data;
  }

  async getPlatformAnalyticsDashboard<T>(options?: {
    period?: string;
    date_from?: string;
    date_to?: string;
  }): Promise<T> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<T>>(
        `${this.apiBaseUrl}/api/v1/admin/analytics/dashboard`,
        {
          adminParam: {
            actionType: 'getPlatformAnalyticsDashboard',
            actionData: {
              ...(options?.period ? { period: options.period } : {}),
              ...(options?.date_from ? { date_from: options.date_from } : {}),
              ...(options?.date_to ? { date_to: options.date_to } : {}),
            },
          },
        },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Platform analytics are unavailable.');
    }
    return response.data;
  }

  async exportPlatformAnalytics<T>(
    format: 'pdf' | 'xlsx' | 'csv',
    options?: {
      period?: string;
      date_from?: string;
      date_to?: string;
    },
  ): Promise<T> {
    const response = await firstValueFrom(
      this.http.post<DashboardApiResponse<T>>(
        `${this.apiBaseUrl}/api/v1/admin/analytics/export`,
        {
          adminParam: {
            actionType: 'exportPlatformAnalytics',
            actionData: {
              format,
              ...(options?.period ? { period: options.period } : {}),
              ...(options?.date_from ? { date_from: options.date_from } : {}),
              ...(options?.date_to ? { date_to: options.date_to } : {}),
            },
          },
        },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to export platform analytics.');
    }
    return response.data;
  }
}
