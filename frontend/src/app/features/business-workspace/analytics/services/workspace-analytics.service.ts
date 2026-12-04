import { Injectable, inject } from '@angular/core';
import { Observable, from } from 'rxjs';
import { DashboardApiService } from '../../../../core/dashboard/dashboard-api.service';
import type {
  AnalyticsExportFormat,
  AnalyticsExportPayload,
  AnalyticsFilterState,
  WorkspaceAnalyticsResponse,
} from '../models/analytics.models';

@Injectable({ providedIn: 'root' })
export class WorkspaceAnalyticsService {
  private readonly dashboardApi = inject(DashboardApiService);

  loadAnalytics(
    tenantId: number,
    filters: AnalyticsFilterState,
  ): Observable<WorkspaceAnalyticsResponse> {
    return from(
      this.dashboardApi.getBusinessAnalytics<WorkspaceAnalyticsResponse>(tenantId, {
        period: filters.period,
        date_from: filters.period === 'custom' ? filters.date_from : undefined,
        date_to: filters.period === 'custom' ? filters.date_to : undefined,
        order_status: filters.order_status || undefined,
        payment_status: filters.payment_status || undefined,
        order_channel: filters.order_channel || undefined,
      }),
    );
  }

  async exportReport(
    tenantId: number,
    format: AnalyticsExportFormat,
    filters: AnalyticsFilterState,
  ): Promise<void> {
    const payload = await this.dashboardApi.exportBusinessAnalytics<AnalyticsExportPayload>(
      tenantId,
      format,
      {
        period: filters.period,
        date_from: filters.period === 'custom' ? filters.date_from : undefined,
        date_to: filters.period === 'custom' ? filters.date_to : undefined,
        order_status: filters.order_status || undefined,
        payment_status: filters.payment_status || undefined,
        order_channel: filters.order_channel || undefined,
      },
    );

    const binary = atob(payload.content_base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) {
      bytes[i] = binary.charCodeAt(i);
    }
    const blob = new Blob([bytes], { type: payload.mime_type });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = payload.filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
  }
}
