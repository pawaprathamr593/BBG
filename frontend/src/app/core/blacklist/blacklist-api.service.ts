import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { ApiResponse } from '../auth/auth.models';
import { API_BASE_URL } from '../config/api-base-url';
import {
  BlacklistListResponse,
  BlacklistMatchMode,
  BlacklistValidationResult,
} from './blacklist.models';

@Injectable({ providedIn: 'root' })
export class BlacklistApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = inject(API_BASE_URL);

  private post<T>(
    path: string,
    actionType: string,
    actionData: Record<string, unknown> = {},
  ): Promise<ApiResponse<T>> {
    return firstValueFrom(
      this.http.post<ApiResponse<T>>(`${this.apiBaseUrl}/api/v1/blacklist/${path}`, {
        blacklistParam: {
          actionType,
          actionData,
        },
      }),
    );
  }

  async validateFields(
    fields: Record<string, string | null | undefined>,
  ): Promise<BlacklistValidationResult> {
    const payload: Record<string, string> = {};
    for (const [key, val] of Object.entries(fields)) {
      if (typeof val === 'string' && val.trim().length > 0) {
        payload[key] = val;
      }
    }
    if (Object.keys(payload).length === 0) {
      return { valid: true, errors: {} };
    }
    const res = await this.post<BlacklistValidationResult>('validate', 'validateContent', {
      fields: payload,
    });
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      return { valid: true, errors: {} };
    }
    return res.data;
  }

  async listEntries(
    filters: {
      page?: number;
      page_size?: number;
      search?: string;
      match_mode?: string;
      is_active?: number | null;
    } = {},
  ): Promise<BlacklistListResponse> {
    const res = await this.post<BlacklistListResponse>('admin/list', 'listBlacklist', {
      ...filters,
    });
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to load blacklist entries.');
    }
    return res.data;
  }

  async createEntry(payload: {
    term: string;
    match_mode: BlacklistMatchMode;
    is_active?: number;
    notes?: string | null;
  }): Promise<{ id: number }> {
    const res = await this.post<{ id: number }>('admin/create', 'createBlacklistEntry', payload);
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to create blacklist entry.');
    }
    return res.data;
  }

  async updateEntry(payload: {
    id: number;
    term: string;
    match_mode: BlacklistMatchMode;
    is_active?: number;
    notes?: string | null;
  }): Promise<{ id: number }> {
    const res = await this.post<{ id: number }>('admin/update', 'updateBlacklistEntry', payload);
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to update blacklist entry.');
    }
    return res.data;
  }

  async toggleEntry(id: number, isActive: boolean): Promise<void> {
    const res = await this.post<{ id: number }>('admin/toggle', 'toggleBlacklistEntry', {
      id,
      is_active: isActive ? 1 : 0,
    });
    if (res.status !== 'SUCCESS') {
      throw new Error(res.msgArr?.join(' ') || 'Unable to toggle blacklist entry.');
    }
  }

  async deleteEntry(id: number): Promise<void> {
    const res = await this.post<{ deleted: boolean }>('admin/delete', 'deleteBlacklistEntry', {
      id,
    });
    if (res.status !== 'SUCCESS') {
      throw new Error(res.msgArr?.join(' ') || 'Unable to delete blacklist entry.');
    }
  }

  extractBlacklistError(error: unknown): BlacklistValidationResult | null {
    const body =
      error instanceof HttpErrorResponse
        ? (error.error as Record<string, unknown> | null)
        : (error as Record<string, unknown> | null);
    if (!body || typeof body !== 'object') {
      return null;
    }
    const data = body['data'] as Record<string, unknown> | undefined;
    if (body['code'] === 'BLACKLISTED_CONTENT' || data?.['code'] === 'BLACKLISTED_CONTENT') {
      return {
        valid: false,
        code: 'BLACKLISTED_CONTENT',
        message:
          (typeof data?.['message'] === 'string' && data['message']) ||
          'Your content contains restricted words or phrases. Please edit the highlighted content before submitting.',
        errors: (data?.['errors'] as BlacklistValidationResult['errors']) ?? {},
      };
    }
    return null;
  }
}
