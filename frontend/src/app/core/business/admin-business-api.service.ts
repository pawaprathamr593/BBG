import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../auth/auth.service';
import { API_BASE_URL } from '../config/api-base-url';

interface AdminApiEnvelope<T> {
  status: 'SUCCESS' | 'FAILED' | 'EXCEPTION';
  msgArr?: string[];
  data?: T | [];
}

export interface AdminBusinessListItem {
  business_id: number;
  tenant_id: number;
  tenant_code?: string | null;
  tenant_name?: string | null;
  tenant_type?: string | null;
  tenant_status: string;
  business_name: string;
  business_slug?: string | null;
  business_description?: string | null;
  primary_category_id?: number | null;
  category_name?: string | null;
  business_phone?: string | null;
  whatsapp_number?: string | null;
  business_email?: string | null;
  logo_url?: string | null;
  cover_image_url?: string | null;
  city?: string | null;
  state?: string | null;
  country_code?: string | null;
  approval_status: string;
  approved_by?: number | null;
  approved_by_name?: string | null;
  approved_on?: string | null;
  rejection_reason?: string | null;
  publication_status?: string | null;
  created_on?: string | null;
  updated_on?: string | null;
  owner_name?: string | null;
  owner_email?: string | null;
  owner_mobile?: string | null;
  latest_plan_name?: string | null;
  latest_subscription_status?: string | null;
}

export interface AdminBusinessSubscriptionSummary {
  subscription_id: number;
  plan_id: number;
  plan_code?: string | null;
  plan_name?: string | null;
  billing_cycle?: string | null;
  amount?: number | string | null;
  currency?: string | null;
  bcn?: string | null;
  starts_on?: string | null;
  ends_on?: string | null;
  approved_on?: string | null;
  created_on?: string | null;
  subscription_status: string;
  raw_subscription_status?: string | null;
}

export interface AdminBusinessAuditEntry {
  action_type: string;
  actor_name: string;
  actor_email?: string;
  occurred_on: string;
  reason?: string | null;
  previous_approval_status?: string | null;
  new_approval_status?: string | null;
  previous_tenant_status?: string | null;
  new_tenant_status?: string | null;
}

export interface AdminBusinessDetail extends AdminBusinessListItem {
  id: number;
  address_line_1?: string | null;
  address_line_2?: string | null;
  postal_code?: string | null;
  latitude?: number | string | null;
  longitude?: number | string | null;
  tenant_updated_on?: string | null;
  storefront_title?: string | null;
  storefront_status?: string | null;
  show_prices?: number | boolean | null;
  accept_online_orders?: number | boolean | null;
  whatsapp_enabled?: number | boolean | null;
  subscription_summary?: AdminBusinessSubscriptionSummary | null;
  audit_history?: AdminBusinessAuditEntry[];
}

export interface AdminBusinessStatusCounts {
  all: number;
  pending: number;
  active: number;
  approved: number;
  rejected: number;
  terminated: number;
  draft: number;
}

export interface AdminBusinessListResponse {
  items: AdminBusinessListItem[];
  pagination: {
    page: number;
    page_size: number;
    total: number;
  };
  counts: AdminBusinessStatusCounts;
}

export interface AdminBusinessListFilters {
  status?: string;
  approval_status?: string;
  tenant_status?: string;
  search?: string;
  category_id?: number;
  registered_from?: string;
  registered_to?: string;
  status_from?: string;
  status_to?: string;
  sort_by?: string;
  sort_dir?: 'ASC' | 'DESC';
  page?: number;
  page_size?: number;
}

export interface AdminCategoryOption {
  id: number;
  category_name: string;
}

@Injectable({ providedIn: 'root' })
export class AdminBusinessApiService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly apiBaseUrl = inject(API_BASE_URL);

  private get headers(): HttpHeaders {
    const token = this.auth.accessToken();
    return token ? new HttpHeaders({ Authorization: `Bearer ${token}` }) : new HttpHeaders();
  }

  private adminPayload(actionType: string, actionData: Record<string, unknown> = {}) {
    return { adminParam: { actionType, actionData } };
  }

  private async postAdmin<T>(
    url: string,
    actionType: string,
    actionData: Record<string, unknown> = {},
  ): Promise<T> {
    const res = await firstValueFrom(
      this.http.post<AdminApiEnvelope<T>>(
        `${this.apiBaseUrl}${url}`,
        this.adminPayload(actionType, actionData),
        { headers: this.headers },
      ),
    );
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Administration request failed.');
    }
    return res.data;
  }

  listBusinesses(filters: AdminBusinessListFilters = {}): Promise<AdminBusinessListResponse> {
    return this.postAdmin<AdminBusinessListResponse>(
      '/api/v1/admin/businesses/list',
      'listAdminBusinesses',
      { ...filters },
    );
  }

  getBusinessDetail(businessId: number): Promise<AdminBusinessDetail> {
    return this.postAdmin<AdminBusinessDetail>(
      '/api/v1/admin/businesses/detail',
      'getBusinessForReview',
      { business_id: businessId },
    );
  }

  async listCategories(): Promise<AdminCategoryOption[]> {
    const data = await this.postAdmin<{ items?: AdminCategoryOption[] }>(
      '/api/v1/admin/categories/list',
      'listAdminCategories',
      { page: 1, page_size: 100 },
    );
    return Array.isArray(data?.items) ? data.items : [];
  }

  approveBusiness(businessId: number, reason?: string): Promise<Record<string, unknown>> {
    return this.postAdmin<Record<string, unknown>>(
      '/api/v1/admin/businesses/approve',
      'approveBusiness',
      {
        business_id: businessId,
        ...(reason ? { reason } : {}),
      },
    );
  }

  rejectBusiness(businessId: number, reason: string): Promise<Record<string, unknown>> {
    return this.postAdmin<Record<string, unknown>>(
      '/api/v1/admin/businesses/reject',
      'rejectBusiness',
      { business_id: businessId, reason },
    );
  }

  reopenBusiness(businessId: number, reason?: string): Promise<Record<string, unknown>> {
    return this.postAdmin<Record<string, unknown>>(
      '/api/v1/admin/businesses/reopen',
      'reopenBusinessReview',
      {
        business_id: businessId,
        ...(reason ? { reason } : {}),
      },
    );
  }

  terminateBusiness(businessId: number, reason: string): Promise<Record<string, unknown>> {
    return this.postAdmin<Record<string, unknown>>(
      '/api/v1/admin/businesses/terminate',
      'terminateBusiness',
      { business_id: businessId, reason },
    );
  }

  reactivateBusiness(businessId: number, reason?: string): Promise<Record<string, unknown>> {
    return this.postAdmin<Record<string, unknown>>(
      '/api/v1/admin/businesses/reactivate',
      'reactivateBusiness',
      {
        business_id: businessId,
        ...(reason ? { reason } : {}),
      },
    );
  }
}
