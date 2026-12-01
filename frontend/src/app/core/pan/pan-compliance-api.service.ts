import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../auth/auth.service';
import { API_BASE_URL } from '../config/api-base-url';
import { S3UploadService } from '../storage/s3-upload.service';

export type PanOwnerType = 'BUSINESS' | 'INDIVIDUAL';
export type PanVerificationStatus = 'PENDING' | 'VERIFIED' | 'REJECTED';
export type PanRequirementStatus = 'NOT_REVIEWED' | 'REQUIRED' | 'NOT_REQUIRED';

export interface PanSubmissionRecord {
  id: number;
  tenant_id: number;
  pan_owner_type: PanOwnerType;
  pan_masked: string;
  pan_full?: string;
  pan_holder_name: string | null;
  verification_status: PanVerificationStatus;
  submitted_on: string;
  verified_by?: number | null;
  verified_on?: string | null;
  rejection_reason?: string | null;
  is_current?: number;
  document_id?: number | null;
  original_file_name?: string | null;
  mime_type?: string | null;
  file_size?: number | null;
  document_download_url?: string | null;
}

export interface PanRequirementRecord {
  id?: number;
  tenant_id: number;
  requirement_status: PanRequirementStatus;
  reason: string | null;
  due_on: string | null;
  requested_on: string | null;
}

export interface BusinessPanStatusResponse {
  current: PanSubmissionRecord | null;
  history: PanSubmissionRecord[];
  requirement: PanRequirementRecord;
}

export interface AdminPanQueueItem {
  business_id: number;
  tenant_id: number;
  business_name: string;
  business_slug: string;
  approval_status: string;
  tenant_code: string;
  tenant_status: string;
  pan_id: number | null;
  pan_owner_type: PanOwnerType | null;
  pan_masked: string | null;
  pan_holder_name: string | null;
  verification_status: PanVerificationStatus | null;
  submitted_on: string | null;
  verified_on: string | null;
  rejection_reason: string | null;
  requirement_status: PanRequirementStatus;
  requirement_reason: string | null;
  requirement_due_on: string | null;
  requirement_requested_on: string | null;
}

export interface PanSubmissionPayload {
  tenant_id?: number;
  pan_owner_type: PanOwnerType;
  pan_number: string;
  pan_holder_name?: string;
  s3_object_key: string;
  original_file_name: string;
  mime_type: string;
  file_size: number;
}

interface ApiEnvelope<T> {
  status: 'SUCCESS' | 'FAILED' | 'EXCEPTION';
  msgArr: string[];
  data: T | [];
}

@Injectable({ providedIn: 'root' })
export class PanComplianceApiService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly apiBaseUrl = inject(API_BASE_URL);
  private readonly s3Upload = inject(S3UploadService);

  async getMyBusinessPan(tenantId: number): Promise<BusinessPanStatusResponse> {
    return this.postBusiness<BusinessPanStatusResponse>(
      '/api/v1/business/pan/get',
      'getMyBusinessPan',
      { tenant_id: tenantId },
    );
  }

  async uploadPanDocument(
    tenantId: number,
    file: File,
    onProgress?: (progress: number) => void,
  ): Promise<{ object_key: string; original_file_name: string; mime_type: string; file_size: number }> {
    const ticket = await this.postBusiness<{
      upload_url: string;
      object_key: string;
      required_headers: Record<string, string>;
    }>('/api/v1/business/pan/upload-url', 'generatePanDocumentUploadUrl', {
      tenant_id: tenantId,
      mime_type: file.type,
      file_size: file.size,
    });
    await this.s3Upload.upload(ticket.upload_url, file, ticket.required_headers, onProgress);
    return {
      object_key: ticket.object_key,
      original_file_name: file.name,
      mime_type: file.type,
      file_size: file.size,
    };
  }

  async saveBusinessPan(payload: PanSubmissionPayload): Promise<PanSubmissionRecord> {
    return this.postBusiness<PanSubmissionRecord>(
      '/api/v1/business/pan/save',
      'saveBusinessPan',
      payload as unknown as Record<string, unknown>,
    );
  }

  async listAdminPanQueue(filters: {
    verification_status?: string;
    requirement_status?: string;
    search?: string;
    page?: number;
    page_size?: number;
  }): Promise<{ items: AdminPanQueueItem[]; pagination: { page: number; page_size: number; count: number } }> {
    return this.postAdmin('/api/v1/admin/businesses/pan/queue', 'listAdminPanQueue', filters);
  }

  async getAdminPanDetail(
    tenantId: number,
    includeFullPan = false,
  ): Promise<BusinessPanStatusResponse> {
    return this.postAdmin('/api/v1/admin/businesses/pan/detail', 'getAdminPanDetail', {
      tenant_id: tenantId,
      include_full_pan: includeFullPan,
    });
  }

  async verifyBusinessPan(panId: number): Promise<{ pan_id: number; verification_status: string }> {
    return this.postAdmin('/api/v1/admin/businesses/pan/verify', 'verifyBusinessPan', {
      pan_id: panId,
    });
  }

  async rejectBusinessPan(
    panId: number,
    reason: string,
  ): Promise<{ pan_id: number; verification_status: string; rejection_reason: string }> {
    return this.postAdmin('/api/v1/admin/businesses/pan/reject', 'rejectBusinessPan', {
      pan_id: panId,
      reason,
    });
  }

  async setBusinessPanRequirement(payload: {
    tenant_id: number;
    requirement_status: 'REQUIRED' | 'NOT_REQUIRED';
    reason?: string;
    due_on?: string;
  }): Promise<PanRequirementRecord> {
    return this.postAdmin(
      '/api/v1/admin/businesses/pan/requirement/save',
      'setBusinessPanRequirement',
      payload,
    );
  }

  private async postBusiness<T>(
    path: string,
    actionType: string,
    actionData: Record<string, unknown>,
  ): Promise<T> {
    const res = await firstValueFrom(
      this.http.post<ApiEnvelope<T>>(
        `${this.apiBaseUrl}${path}`,
        { businessParam: { actionType, actionData } },
        { headers: this.authHeaders() },
      ),
    );
    if (res.status !== 'SUCCESS' || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.[0] || 'PAN request failed.');
    }
    return res.data;
  }

  private async postAdmin<T>(
    path: string,
    actionType: string,
    actionData: Record<string, unknown>,
  ): Promise<T> {
    const res = await firstValueFrom(
      this.http.post<ApiEnvelope<T>>(
        `${this.apiBaseUrl}${path}`,
        { adminParam: { actionType, actionData } },
        { headers: this.authHeaders() },
      ),
    );
    if (res.status !== 'SUCCESS' || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.[0] || 'Admin PAN request failed.');
    }
    return res.data;
  }

  private authHeaders(): HttpHeaders {
    const token = this.auth.accessToken();
    return token ? new HttpHeaders({ Authorization: `Bearer ${token}` }) : new HttpHeaders();
  }
}
