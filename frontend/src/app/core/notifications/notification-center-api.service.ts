import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { ApiResponse } from '../auth/auth.models';
import { API_BASE_URL } from '../config/api-base-url';

export interface VapidPublicKeyResponse {
  configured: boolean;
  public_key: string | null;
  subject_configured: boolean;
}

export interface UserNotificationItem {
  id: number;
  tenant_id: number | null;
  notification_type: string;
  title: string;
  message: string;
  reference_type: string | null;
  reference_id: number | null;
  is_read: number | boolean;
  read_on: string | null;
  created_on: string;
}

export interface NotificationListResponse {
  items: UserNotificationItem[];
  unread_count: number;
}

export interface NotificationDeviceItem {
  id: number;
  device_key: string;
  device_name: string | null;
  device_type: string | null;
  platform: string | null;
  token_status: string;
  last_active_on: string | null;
  revoked_on: string | null;
}

export interface NotificationPreferenceItem {
  id?: number;
  tenant_id?: number | null;
  notification_type: string;
  channel: 'PUSH' | 'IN_APP';
  is_enabled: number | boolean;
}

@Injectable({ providedIn: 'root' })
export class NotificationCenterApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = inject(API_BASE_URL);

  private post<T>(path: string, actionType: string, actionData: Record<string, unknown> = {}): Promise<ApiResponse<T>> {
    return firstValueFrom(
      this.http.post<ApiResponse<T>>(`${this.apiBaseUrl}/api/v1/notifications/${path}`, {
        notificationParam: {
          actionType,
          actionData,
        },
      }),
    );
  }

  async getVapidPublicKey(): Promise<VapidPublicKeyResponse> {
    const res = await this.post<VapidPublicKeyResponse>('vapid-public-key', 'getVapidPublicKey');
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to load push configuration.');
    }
    return res.data;
  }

  async listDevices(): Promise<NotificationDeviceItem[]> {
    const res = await this.post<{ items?: NotificationDeviceItem[] }>('devices/list', 'listDevices');
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to load registered devices.');
    }
    return res.data.items ?? [];
  }

  async registerDevice(payload: {
    device_key: string;
    push_token: string;
    device_name: string;
    device_type: string;
    platform: string;
  }): Promise<{ id: number; token_status: string }> {
    const res = await this.post<{ id: number; token_status: string }>(
      'devices/register',
      'registerDevice',
      payload,
    );
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to register device for push notifications.');
    }
    return res.data;
  }

  async revokeDevice(deviceKey: string): Promise<void> {
    const res = await this.post<{ revoked: boolean }>('devices/revoke', 'revokeDevice', {
      device_key: deviceKey,
    });
    if (res.status !== 'SUCCESS') {
      throw new Error(res.msgArr?.join(' ') || 'Unable to revoke push device.');
    }
  }

  async listNotifications(page = 1, pageSize = 20): Promise<NotificationListResponse> {
    const res = await this.post<NotificationListResponse>('list', 'listNotifications', {
      page,
      page_size: pageSize,
    });
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to load notifications.');
    }
    return {
      items: res.data.items ?? [],
      unread_count: Number(res.data.unread_count ?? 0),
    };
  }

  async markRead(notificationId: number): Promise<void> {
    const res = await this.post<{ updated: boolean }>('read', 'markNotificationRead', {
      notification_id: notificationId,
    });
    if (res.status !== 'SUCCESS') {
      throw new Error(res.msgArr?.join(' ') || 'Unable to mark notification as read.');
    }
  }

  async markAllRead(): Promise<void> {
    const res = await this.post<{ updated_count: number }>('read-all', 'markAllNotificationsRead');
    if (res.status !== 'SUCCESS') {
      throw new Error(res.msgArr?.join(' ') || 'Unable to mark all notifications as read.');
    }
  }

  async listPreferences(): Promise<NotificationPreferenceItem[]> {
    const res = await this.post<{ items?: NotificationPreferenceItem[] }>(
      'preferences/list',
      'listPreferences',
    );
    if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
      throw new Error(res.msgArr?.join(' ') || 'Unable to load notification preferences.');
    }
    return res.data.items ?? [];
  }

  async savePreference(payload: {
    notification_type: string;
    channel: 'PUSH' | 'IN_APP';
    is_enabled: boolean;
    tenant_id?: number | null;
  }): Promise<void> {
    const res = await this.post<{ id: number; is_enabled: number }>('preferences/save', 'savePreference', {
      notification_type: payload.notification_type,
      channel: payload.channel,
      is_enabled: payload.is_enabled ? 1 : 0,
      ...(payload.tenant_id ? { tenant_id: payload.tenant_id } : {}),
    });
    if (res.status !== 'SUCCESS') {
      throw new Error(res.msgArr?.join(' ') || 'Unable to save notification preference.');
    }
  }
}
