import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { API_BASE_URL } from '../config/api-base-url';
import { ApiResponse } from '../auth/auth.models';
import { AuthService } from '../auth/auth.service';

export type EnquiryStatus = 'PENDING' | 'RESPONDED' | 'CLOSED';
export type EnquiryStatusFilter = 'ALL' | 'UNREAD' | EnquiryStatus;

export interface EnquiryListItem {
  id: number;
  tenant_id?: number;
  product_id?: number | null;
  enquiry_number: string;
  subject: string | null;
  enquiry_status: EnquiryStatus;
  responded_on: string | null;
  closed_on: string | null;
  created_on: string;
  customer_last_read_msg_id?: number | null;
  tenant_last_read_msg_id?: number | null;
  business_name?: string | null;
  business_slug?: string | null;
  business_logo_path?: string | null;
  customer_name?: string | null;
  customer_email?: string | null;
  customer_mobile?: string | null;
  product_name?: string | null;
  latest_message_id?: number | null;
  last_message?: string | null;
  last_message_on?: string | null;
  last_sender_type?: 'CUSTOMER' | 'TENANT' | null;
  unread_count?: number;
}

export interface EnquiryMessage {
  id: number;
  enquiry_id: number;
  sender_user_id: number | null;
  sender_type: 'CUSTOMER' | 'TENANT';
  sender_name?: string | null;
  message: string;
  sent_on: string;
  localStatus?: 'SENDING' | 'FAILED';
}

export interface EnquiryDetail extends EnquiryListItem {
  message: string;
  customer_identity_id?: number | null;
}

export interface EnquiryListResponse {
  items: EnquiryListItem[];
  pagination: {
    page: number;
    page_size: number;
    total: number;
  };
}

export interface EnquiryDetailResponse {
  enquiry: EnquiryDetail;
  messages: EnquiryMessage[];
}

export interface EnquiryUpdatesResponse {
  enquiry_status: EnquiryStatus;
  customer_last_read_msg_id: number | null;
  tenant_last_read_msg_id: number | null;
  messages: EnquiryMessage[];
}

@Injectable({ providedIn: 'root' })
export class EnquiryApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = inject(API_BASE_URL);
  private readonly auth = inject(AuthService);

  createEnquiry(payload: {
    business_slug?: string;
    tenant_id?: number;
    product_id?: number;
    subject?: string;
    message: string;
    full_name?: string;
    mobile?: string;
    email?: string;
  }): Observable<
    ApiResponse<{
      id: number;
      enquiry_number: string;
      enquiry_status: EnquiryStatus;
      message_id?: number;
    }>
  > {
    return this.http.post<
      ApiResponse<{
        id: number;
        enquiry_number: string;
        enquiry_status: EnquiryStatus;
        message_id?: number;
      }>
    >(
      `${this.apiBaseUrl}/api/v1/enquiries/create`,
      {
        enquiryParam: {
          actionType: 'createCustomerEnquiry',
          actionData: payload,
        },
      },
      { withCredentials: true },
    );
  }

  listMyEnquiries(options?: {
    page?: number;
    page_size?: number;
    status_filter?: EnquiryStatusFilter;
    search?: string;
  }): Observable<ApiResponse<EnquiryListResponse>> {
    return this.http.post<ApiResponse<EnquiryListResponse>>(
      `${this.apiBaseUrl}/api/v1/enquiries/mine/list`,
      {
        enquiryParam: {
          actionType: 'listMyEnquiries',
          actionData: {
            page: options?.page ?? 1,
            page_size: options?.page_size ?? 25,
            status_filter: options?.status_filter ?? 'ALL',
            search: options?.search ?? '',
          },
        },
      },
      { withCredentials: true },
    );
  }

  getMyEnquiry(
    enquiryId: number,
    options?: { after_message_id?: number; before_message_id?: number },
  ): Observable<ApiResponse<EnquiryDetailResponse>> {
    return this.http.post<ApiResponse<EnquiryDetailResponse>>(
      `${this.apiBaseUrl}/api/v1/enquiries/mine/detail`,
      {
        enquiryParam: {
          actionType: 'getMyEnquiry',
          actionData: {
            enquiry_id: enquiryId,
            ...options,
          },
        },
      },
      { withCredentials: true },
    );
  }

  replyToMyEnquiry(
    enquiryId: number,
    message: string,
  ): Observable<ApiResponse<{ enquiry_id: number; message_id: number }>> {
    return this.http.post<ApiResponse<{ enquiry_id: number; message_id: number }>>(
      `${this.apiBaseUrl}/api/v1/enquiries/mine/reply`,
      {
        enquiryParam: {
          actionType: 'replyToMyEnquiry',
          actionData: { enquiry_id: enquiryId, message },
        },
      },
      { withCredentials: true },
    );
  }

  listTenantEnquiries(
    tenantId: number,
    options?: {
      page?: number;
      page_size?: number;
      status_filter?: EnquiryStatusFilter;
      search?: string;
    },
  ): Observable<ApiResponse<EnquiryListResponse>> {
    return this.http.post<ApiResponse<EnquiryListResponse>>(
      `${this.apiBaseUrl}/api/v1/enquiries/tenant/list`,
      {
        enquiryParam: {
          actionType: 'listTenantEnquiries',
          actionData: {
            tenant_id: tenantId,
            page: options?.page ?? 1,
            page_size: options?.page_size ?? 25,
            status_filter: options?.status_filter ?? 'ALL',
            search: options?.search ?? '',
          },
        },
      },
      { withCredentials: true },
    );
  }

  getTenantEnquiry(
    tenantId: number,
    enquiryId: number,
    options?: { after_message_id?: number; before_message_id?: number },
  ): Observable<ApiResponse<EnquiryDetailResponse>> {
    return this.http.post<ApiResponse<EnquiryDetailResponse>>(
      `${this.apiBaseUrl}/api/v1/enquiries/tenant/detail`,
      {
        enquiryParam: {
          actionType: 'getTenantEnquiry',
          actionData: {
            tenant_id: tenantId,
            enquiry_id: enquiryId,
            ...options,
          },
        },
      },
      { withCredentials: true },
    );
  }

  respondToEnquiry(
    tenantId: number,
    enquiryId: number,
    message: string,
  ): Observable<ApiResponse<{ id: number; message_id?: number }>> {
    return this.http.post<ApiResponse<{ id: number; message_id?: number }>>(
      `${this.apiBaseUrl}/api/v1/enquiries/tenant/respond`,
      {
        enquiryParam: {
          actionType: 'respondToEnquiry',
          actionData: {
            tenant_id: tenantId,
            enquiry_id: enquiryId,
            message,
          },
        },
      },
      { withCredentials: true },
    );
  }

  closeEnquiry(tenantId: number, enquiryId: number): Observable<ApiResponse<{ id: number }>> {
    return this.http.post<ApiResponse<{ id: number }>>(
      `${this.apiBaseUrl}/api/v1/enquiries/tenant/close`,
      {
        enquiryParam: {
          actionType: 'closeEnquiry',
          actionData: { tenant_id: tenantId, enquiry_id: enquiryId },
        },
      },
      { withCredentials: true },
    );
  }

  reopenEnquiry(tenantId: number, enquiryId: number): Observable<ApiResponse<{ id: number }>> {
    return this.http.post<ApiResponse<{ id: number }>>(
      `${this.apiBaseUrl}/api/v1/enquiries/tenant/reopen`,
      {
        enquiryParam: {
          actionType: 'reopenEnquiry',
          actionData: { tenant_id: tenantId, enquiry_id: enquiryId },
        },
      },
      { withCredentials: true },
    );
  }

  markRead(
    enquiryId: number,
    lastReadMessageId: number,
    tenantId?: number | null,
  ): Observable<ApiResponse<{ enquiry_id: number; last_read_msg_id: number }>> {
    return this.http.post<ApiResponse<{ enquiry_id: number; last_read_msg_id: number }>>(
      `${this.apiBaseUrl}/api/v1/enquiries/read`,
      {
        enquiryParam: {
          actionType: 'markEnquiryRead',
          actionData: {
            enquiry_id: enquiryId,
            last_read_message_id: lastReadMessageId,
            ...(tenantId ? { tenant_id: tenantId } : {}),
          },
        },
      },
      { withCredentials: true },
    );
  }

  getUpdates(
    enquiryId: number,
    afterMessageId: number,
    tenantId?: number | null,
  ): Observable<ApiResponse<EnquiryUpdatesResponse>> {
    return this.http.post<ApiResponse<EnquiryUpdatesResponse>>(
      `${this.apiBaseUrl}/api/v1/enquiries/updates`,
      {
        enquiryParam: {
          actionType: 'getEnquiryUpdates',
          actionData: {
            enquiry_id: enquiryId,
            after_message_id: afterMessageId,
            ...(tenantId ? { tenant_id: tenantId } : {}),
          },
        },
      },
      { withCredentials: true },
    );
  }

  buildStreamUrl(enquiryId: number, afterMessageId: number, tenantId?: number | null): string {
    const params = new URLSearchParams({
      enquiry_id: String(enquiryId),
      after_message_id: String(afterMessageId),
    });
    if (tenantId) {
      params.set('tenant_id', String(tenantId));
    }
    const token = this.auth.accessToken();
    if (token) {
      params.set('token', token);
    }
    return `${this.apiBaseUrl}/api/v1/enquiries/stream?${params.toString()}`;
  }
}
