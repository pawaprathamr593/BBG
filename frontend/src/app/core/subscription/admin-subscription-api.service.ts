import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../auth/auth.service';
import { API_BASE_URL } from '../config/api-base-url';
import { S3UploadService } from '../storage/s3-upload.service';

interface AdminApiEnvelope<T> {
  status: 'SUCCESS' | 'FAILED' | 'EXCEPTION';
  msgArr?: string[];
  data?: T | [];
}

interface UploadUrlResponse {
  upload_url: string;
  object_key: string;
  method: 'PUT';
  headers: Record<string, string>;
  expires_in: number;
}

export interface AdminSubscriptionFilterParams {
  status?: string;
  search?: string;
  tenant_identifier?: string;
  plan_id?: number;
  submitted_from?: string;
  submitted_to?: string;
  reviewed_from?: string;
  reviewed_to?: string;
  page?: number;
  page_size?: number;
}

export interface AdminSubscriptionListItem {
  subscription_id: number;
  tenant_id: number;
  tenant_code: string;
  tenant_name: string;
  business_id: number | null;
  business_name: string;
  owner_user_id: number | null;
  owner_name: string | null;
  owner_email: string | null;
  plan_id: number;
  plan_code: string;
  plan_name: string;
  billing_cycle: string;
  upgrade_from_subscription_id: number | null;
  request_type: 'INITIAL' | 'RENEWAL' | 'UPGRADE' | string;
  subscription_status: string;
  raw_subscription_status: string;
  amount: string | number;
  currency: string;
  bcn: string | null;
  starts_on: string | null;
  ends_on: string | null;
  approved_on: string | null;
  approval_reason: string | null;
  rejection_reason: string | null;
  created_on: string;
  updated_on: string;
  proof_id: number | null;
  payment_reference: string | null;
  submitted_on: string | null;
  latest_proof_review_status: string | null;
  proof_count: number | string;
  attachment_count: number | string;
  is_resubmission: number | boolean;
  reviewed_on: string | null;
  latest_decision: string | null;
}

export interface AdminSubscriptionListResponse {
  items: AdminSubscriptionListItem[];
  pagination: {
    page: number;
    page_size: number;
    total: number;
  };
}

export interface AdminPlanOption {
  id: number;
  plan_code: string;
  plan_name: string;
  billing_cycle: string;
  price: string | number;
  currency: string;
  plan_status: string;
}

export interface AdminSubscriptionProof {
  id: number;
  payment_reference: string | null;
  proof_file_url?: string | null;
  submitted_on: string | null;
  reviewed_by: number | null;
  reviewed_on: string | null;
  review_status: string;
  review_notes: string | null;
  is_latest?: boolean;
}

export interface AdminReviewAttachment {
  id: number;
  tenant_id: number;
  subscription_id: number;
  review_history_id: number | null;
  original_file_name: string;
  file_url?: string | null;
  mime_type: string;
  file_size_bytes: number;
  attachment_note: string | null;
  uploaded_by: number;
  uploader_name: string | null;
  uploaded_on: string;
}

export interface AdminReviewHistoryEntry {
  id: number;
  payment_proof_id: number | null;
  decision: string;
  review_reason: string | null;
  reviewer_user_id: number | null;
  reviewer_name: string | null;
  reviewed_on: string;
  attachments?: AdminReviewAttachment[];
}

export interface AdminSubscriptionComparison {
  id: number;
  plan_id: number;
  plan_code: string;
  plan_name: string;
  billing_cycle: string;
  subscription_status: string;
  amount: string | number;
  currency: string;
  bcn: string | null;
  starts_on: string | null;
  ends_on: string | null;
}

export interface AdminSubscriptionReviewRecord {
  id: number;
  tenant_id: number;
  tenant_code: string;
  tenant_name: string;
  tenant_type: string;
  tenant_status: string;
  upgrade_from_subscription_id: number | null;
  request_type: 'INITIAL' | 'RENEWAL' | 'UPGRADE' | string;
  is_resubmission: number | boolean;
  plan_id: number;
  plan_code: string;
  plan_name: string;
  billing_cycle: string;
  plan_description: string | null;
  subscription_status: string;
  bcn: string | null;
  starts_on: string | null;
  ends_on: string | null;
  approved_on: string | null;
  approval_reason: string | null;
  rejection_reason: string | null;
  amount: string | number;
  currency: string;
  created_on: string;
  business_id: number | null;
  business_name: string | null;
  business_slug: string | null;
  business_description: string | null;
  business_email: string | null;
  business_phone: string | null;
  whatsapp_number: string | null;
  address_line_1: string | null;
  address_line_2: string | null;
  city: string | null;
  state: string | null;
  postal_code: string | null;
  country_code: string | null;
  business_approval_status: string | null;
  business_publication_status: string | null;
  owner_user_id: number | null;
  owner_name: string | null;
  owner_email: string | null;
  owner_mobile: string | null;
  payment_qr_version: number | null;
  payment_payee_name: string | null;
  payment_upi_id: string | null;
  payment_qr_file_url?: string | null;
  payment_instructions: string | null;
}

export interface AdminSubscriptionDetailResponse {
  subscription: AdminSubscriptionReviewRecord;
  current_subscription: AdminSubscriptionComparison | null;
  proofs: AdminSubscriptionProof[];
  attachments: AdminReviewAttachment[];
  review_history: AdminReviewHistoryEntry[];
}

export interface AdminSubscriptionDecisionResult {
  subscription_id: number;
  subscription_status: string;
  bcn?: string;
  starts_on?: string;
  ends_on?: string;
  billing_cycle?: string;
  approval_reason?: string;
  rejection_reason?: string;
  replaced_subscription_id?: number | null;
}

@Injectable({ providedIn: 'root' })
export class AdminSubscriptionApiService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly s3Upload = inject(S3UploadService);
  private readonly apiBaseUrl = inject(API_BASE_URL);

  private get headers(): HttpHeaders {
    return new HttpHeaders({ Authorization: `Bearer ${this.auth.accessToken() ?? ''}` });
  }

  async listSubscriptions(
    filters: AdminSubscriptionFilterParams,
  ): Promise<AdminSubscriptionListResponse> {
    const response = await firstValueFrom(
      this.http.post<AdminApiEnvelope<AdminSubscriptionListResponse>>(
        `${this.apiBaseUrl}/api/v1/admin/subscriptions/list`,
        {
          adminParam: {
            actionType: 'listAdminSubscriptions',
            actionData: { ...filters },
          },
        },
        { headers: this.headers },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to load subscription requests.');
    }
    return response.data;
  }

  async listPlans(): Promise<AdminPlanOption[]> {
    const response = await firstValueFrom(
      this.http.post<AdminApiEnvelope<{ items: AdminPlanOption[] }>>(
        `${this.apiBaseUrl}/api/v1/admin/plans/list`,
        {
          adminParam: {
            actionType: 'listAdminPlans',
            actionData: {},
          },
        },
        { headers: this.headers },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to load subscription plans.');
    }
    return response.data.items ?? [];
  }

  async getSubscriptionDetail(subscriptionId: number): Promise<AdminSubscriptionDetailResponse> {
    const response = await firstValueFrom(
      this.http.post<AdminApiEnvelope<AdminSubscriptionDetailResponse>>(
        `${this.apiBaseUrl}/api/v1/admin/subscriptions/detail`,
        {
          adminParam: {
            actionType: 'getSubscriptionForReview',
            actionData: { subscription_id: subscriptionId },
          },
        },
        { headers: this.headers },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to load subscription review details.');
    }
    return response.data;
  }

  async stageAttachmentUpload(subscriptionId: number, file: File): Promise<string> {
    const uploadResponse = await firstValueFrom(
      this.http.post<AdminApiEnvelope<UploadUrlResponse>>(
        `${this.apiBaseUrl}/api/v1/admin/subscriptions/attachments/upload-url`,
        {
          adminParam: {
            actionType: 'generateAdminSubscriptionAttachmentUploadUrl',
            actionData: {
              subscription_id: subscriptionId,
              original_file_name: file.name,
              mime_type: file.type,
              file_size_bytes: file.size,
            },
          },
        },
        { headers: this.headers },
      ),
    );
    if (
      uploadResponse.status !== 'SUCCESS' ||
      !uploadResponse.data ||
      Array.isArray(uploadResponse.data)
    ) {
      throw new Error(
        uploadResponse.msgArr?.join(' ') || 'Unable to prepare review attachment upload.',
      );
    }
    const upload = uploadResponse.data;
    await this.s3Upload.upload(upload.upload_url, file, upload.headers);
    return upload.object_key;
  }

  async uploadReviewAttachment(
    subscriptionId: number,
    file: File,
    attachmentNote: string,
  ): Promise<AdminReviewAttachment> {
    const objectKey = await this.stageAttachmentUpload(subscriptionId, file);
    const saveResponse = await firstValueFrom(
      this.http.post<AdminApiEnvelope<AdminReviewAttachment>>(
        `${this.apiBaseUrl}/api/v1/admin/subscriptions/attachments/save`,
        {
          adminParam: {
            actionType: 'saveAdminSubscriptionAttachment',
            actionData: {
              subscription_id: subscriptionId,
              original_file_name: file.name,
              file_path: objectKey,
              attachment_note: attachmentNote.trim() || null,
            },
          },
        },
        { headers: this.headers },
      ),
    );
    if (
      saveResponse.status !== 'SUCCESS' ||
      !saveResponse.data ||
      Array.isArray(saveResponse.data)
    ) {
      throw new Error(saveResponse.msgArr?.join(' ') || 'Unable to save review attachment.');
    }
    return saveResponse.data;
  }

  async approveSubscription(payload: {
    subscription_id: number;
    reason: string;
    ends_on?: string | null;
    attachment_file_path?: string | null;
    attachment_original_file_name?: string | null;
    attachment_note?: string | null;
  }): Promise<AdminSubscriptionDecisionResult> {
    const response = await firstValueFrom(
      this.http.post<AdminApiEnvelope<AdminSubscriptionDecisionResult>>(
        `${this.apiBaseUrl}/api/v1/admin/subscriptions/approve`,
        {
          adminParam: {
            actionType: 'approveSubscription',
            actionData: {
              subscription_id: payload.subscription_id,
              reason: payload.reason,
              ...(payload.ends_on ? { ends_on: payload.ends_on } : {}),
              ...(payload.attachment_file_path
                ? {
                    attachment_file_path: payload.attachment_file_path,
                    attachment_original_file_name: payload.attachment_original_file_name,
                    attachment_note: payload.attachment_note || null,
                  }
                : {}),
            },
          },
        },
        { headers: this.headers },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to approve the subscription request.');
    }
    return response.data;
  }

  async rejectSubscription(payload: {
    subscription_id: number;
    reason: string;
    attachment_file_path?: string | null;
    attachment_original_file_name?: string | null;
    attachment_note?: string | null;
  }): Promise<AdminSubscriptionDecisionResult> {
    const response = await firstValueFrom(
      this.http.post<AdminApiEnvelope<AdminSubscriptionDecisionResult>>(
        `${this.apiBaseUrl}/api/v1/admin/subscriptions/reject`,
        {
          adminParam: {
            actionType: 'rejectSubscription',
            actionData: {
              subscription_id: payload.subscription_id,
              reason: payload.reason,
              ...(payload.attachment_file_path
                ? {
                    attachment_file_path: payload.attachment_file_path,
                    attachment_original_file_name: payload.attachment_original_file_name,
                    attachment_note: payload.attachment_note || null,
                  }
                : {}),
            },
          },
        },
        { headers: this.headers },
      ),
    );
    if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data)) {
      throw new Error(response.msgArr?.join(' ') || 'Unable to reject the subscription request.');
    }
    return response.data;
  }
}
