import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { ApiResponse } from '../../../core/auth/auth.models';
import { API_BASE_URL } from '../../../core/config/api-base-url';
import {
  ModerationActionType,
  ModerationListFilters,
  ModerationListResponse,
  ModerationReportDetail,
  ModerationScope,
  ReportableContentType,
} from '../models/moderation.model';

@Injectable({ providedIn: 'root' })
export class ModerationApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = inject(API_BASE_URL);

  private post<T>(
    path: string,
    actionType: string,
    actionData: Record<string, unknown> = {},
  ): Promise<ApiResponse<T>> {
    return firstValueFrom(
      this.http.post<ApiResponse<T>>(`${this.apiBaseUrl}/api/v1/moderation/${path}`, {
        moderationParam: {
          actionType,
          actionData,
        },
      }),
    );
  }

  async createReport(payload: {
    content_type: ReportableContentType;
    content_id: number;
    report_reason: string;
    report_title: string;
    report_description: string;
  }): Promise<{ id: number; report_status: string }> {
    const res = await this.post<{ id: number; report_status: string }>(
      'reports/create',
      'createReport',
      payload,
    );
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to submit report.');
    }
    return res.data;
  }

  async listReports(
    scope: ModerationScope,
    filters: ModerationListFilters = {},
  ): Promise<ModerationListResponse> {
    const isAdmin = scope === 'ADMIN';
    const path = isAdmin ? 'admin/reports/list' : 'owner/reports/list';
    const actionType = isAdmin ? 'listAdminReports' : 'listOwnerReports';
    const res = await this.post<ModerationListResponse>(path, actionType, { ...filters });
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to load moderation reports.');
    }
    return res.data;
  }

  async getReportDetail(
    scope: ModerationScope,
    reportId: number,
    tenantId?: number | null,
  ): Promise<ModerationReportDetail> {
    const isAdmin = scope === 'ADMIN';
    const path = isAdmin ? 'admin/reports/detail' : 'owner/reports/detail';
    const actionType = isAdmin ? 'getAdminReportDetail' : 'getOwnerReportDetail';
    const res = await this.post<ModerationReportDetail>(path, actionType, {
      report_id: reportId,
      ...(tenantId ? { tenant_id: tenantId } : {}),
    });
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to load report details.');
    }
    return res.data;
  }

  async applyAction(
    scope: ModerationScope,
    payload: {
      report_id: number;
      action_type: ModerationActionType;
      reason: string;
      internal_note?: string;
      tenant_id?: number | null;
    },
  ): Promise<{ report_id: number; report_status: string; action_type: string }> {
    const isAdmin = scope === 'ADMIN';
    const path = isAdmin ? 'admin/reports/action' : 'owner/reports/action';
    const actionType = isAdmin ? 'applyAdminModerationAction' : 'applyOwnerModerationAction';
    const res = await this.post<{ report_id: number; report_status: string; action_type: string }>(
      path,
      actionType,
      payload,
    );
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to apply moderation action.');
    }
    return res.data;
  }
}
