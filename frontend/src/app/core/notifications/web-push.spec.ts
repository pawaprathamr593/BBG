import { TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { NotificationCenterApiService } from './notification-center-api.service';
import { NotificationService } from './notification.service';
import { WebPushService } from './web-push.service';

describe('WebPushService', () => {
  const apiMock = {
    getVapidPublicKey: vi.fn(),
    registerDevice: vi.fn(),
    revokeDevice: vi.fn(),
    listNotifications: vi.fn(),
    markRead: vi.fn(),
    markAllRead: vi.fn(),
    listPreferences: vi.fn(),
    savePreference: vi.fn(),
  };

  beforeEach(() => {
    vi.clearAllMocks();
    window.localStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        WebPushService,
        NotificationService,
        { provide: NotificationCenterApiService, useValue: apiMock },
      ],
    });
  });

  it('marks notifications as read and updates unreadCount', async () => {
    const svc = TestBed.inject(WebPushService);
    apiMock.listNotifications.mockResolvedValue({
      items: [
        {
          id: 11,
          tenant_id: 5,
          notification_type: 'ENQUIRY_RECEIVED',
          title: 'New enquiry',
          message: 'Customer asked a question',
          reference_type: 'ENQUIRY',
          reference_id: 99,
          is_read: 0,
          read_on: null,
          created_on: '2026-12-04 10:00:00',
        },
      ],
      unread_count: 1,
    });
    apiMock.markRead.mockResolvedValue(undefined);
    apiMock.markAllRead.mockResolvedValue(undefined);

    await svc.refreshNotifications();
    expect(svc.unreadCount()).toBe(1);

    await svc.markAsRead(11);
    expect(apiMock.markRead).toHaveBeenCalledWith(11);
    expect(svc.unreadCount()).toBe(0);
    expect(svc.notifications()[0].is_read).toBe(1);

    await svc.markAllAsRead();
    expect(apiMock.markAllRead).toHaveBeenCalled();
  });

  it('saves and updates PUSH and IN_APP preferences', async () => {
    const svc = TestBed.inject(WebPushService);
    apiMock.savePreference.mockResolvedValue(undefined);

    await svc.updatePreference('ENQUIRY_RECEIVED', 'PUSH', false);
    expect(apiMock.savePreference).toHaveBeenCalledWith({
      notification_type: 'ENQUIRY_RECEIVED',
      channel: 'PUSH',
      is_enabled: false,
    });
    expect(svc.preferences()[0]).toEqual({
      notification_type: 'ENQUIRY_RECEIVED',
      channel: 'PUSH',
      is_enabled: 0,
    });
  });

  it('revokes stored device key and resets state on logout', async () => {
    const svc = TestBed.inject(WebPushService);
    window.localStorage.setItem('bbg_push_device_key_v1', 'web-test-device-key-123456');
    apiMock.revokeDevice.mockResolvedValue(undefined);

    await svc.revokeOnLogout();
    expect(apiMock.revokeDevice).toHaveBeenCalledWith('web-test-device-key-123456');
    expect(svc.unreadCount()).toBe(0);
    expect(svc.subscribed()).toBe(false);
  });

  it('skips auto-prompt on login when browser permission is denied', async () => {
    const svc = TestBed.inject(WebPushService);
    const enableSpy = vi.spyOn(svc, 'enablePush');
    vi.spyOn(svc, 'supported').mockReturnValue(true);
    vi.spyOn(svc as unknown as { detectPermission: () => string }, 'detectPermission').mockReturnValue('denied');

    await svc.promptAfterLoginIfNeeded();
    expect(enableSpy).not.toHaveBeenCalled();
  });
});
