import { isPlatformBrowser } from '@angular/common';
import { Injectable, PLATFORM_ID, computed, inject, signal } from '@angular/core';
import { Subject } from 'rxjs';
import {
  NotificationCenterApiService,
  NotificationPreferenceItem,
  UserNotificationItem,
} from './notification-center-api.service';
import { NotificationService } from './notification.service';

export type PushPermissionState = NotificationPermission | 'unsupported';

const DEVICE_KEY_STORAGE = 'bbg_push_device_key_v1';

@Injectable({ providedIn: 'root' })
export class WebPushService {
  private readonly platformId = inject(PLATFORM_ID);
  private readonly api = inject(NotificationCenterApiService);
  private readonly toast = inject(NotificationService);
  private readonly isBrowser = isPlatformBrowser(this.platformId);

  readonly supported = signal<boolean>(this.detectSupport());
  readonly permission = signal<PushPermissionState>(this.detectPermission());
  readonly serverConfigured = signal<boolean>(true);
  readonly subscribed = signal<boolean>(false);
  readonly busy = signal<boolean>(false);

  readonly notifications = signal<UserNotificationItem[]>([]);
  readonly unreadCount = signal<number>(0);
  readonly loadingNotifications = signal<boolean>(false);
  readonly notificationsError = signal<string | null>(null);

  readonly preferences = signal<NotificationPreferenceItem[]>([]);
  readonly loadingPreferences = signal<boolean>(false);

  readonly statusLabel = computed(() => {
    if (!this.supported()) {
      return 'Not supported in this browser';
    }
    if (!this.serverConfigured()) {
      return 'Server push key not configured';
    }
    if (this.permission() === 'denied') {
      return 'Blocked in browser settings';
    }
    if (this.subscribed()) {
      return 'Enabled on this device';
    }
    return 'Not enabled on this device';
  });

  private pollTimer: ReturnType<typeof setInterval> | null = null;
  private initializedForSession = false;
  private swMessageBound = false;
  private promptedOnLogin = false;

  readonly pushReceived$ = new Subject<{
    notification_type?: string;
    reference_id?: number | string | null;
    route?: string;
  }>();

  async initForAuthenticatedSession(): Promise<void> {
    if (!this.isBrowser || this.initializedForSession) {
      return;
    }
    this.initializedForSession = true;
    this.supported.set(this.detectSupport());
    this.permission.set(this.detectPermission());
    this.bindServiceWorkerMessages();

    await Promise.all([this.refreshNotifications(), this.syncExistingSubscriptionState()]);

    if (this.pollTimer === null) {
      this.pollTimer = setInterval(() => {
        if (typeof document === 'undefined' || document.visibilityState === 'visible') {
          void this.refreshNotifications({ silent: true });
        }
      }, 60_000);
    }
  }

  resetSessionState(): void {
    this.initializedForSession = false;
    this.promptedOnLogin = false;
    if (this.pollTimer !== null) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }
    this.notifications.set([]);
    this.unreadCount.set(0);
    this.preferences.set([]);
    this.subscribed.set(false);
    this.notificationsError.set(null);
  }

  async syncExistingSubscriptionState(): Promise<void> {
    if (!this.supported()) {
      this.subscribed.set(false);
      return;
    }
    this.permission.set(this.detectPermission());

    try {
      const vapid = await this.api.getVapidPublicKey();
      this.serverConfigured.set(vapid.configured && !!vapid.public_key);
      if (!vapid.configured || !vapid.public_key) {
        this.subscribed.set(false);
        return;
      }

      const registration = await this.getServiceWorkerRegistration();
      if (!registration) {
        this.subscribed.set(false);
        return;
      }

      const sub = await registration.pushManager.getSubscription();
      if (sub && this.permission() === 'granted') {
        await this.registerSubscriptionWithBackend(sub);
        this.subscribed.set(true);
      } else {
        this.subscribed.set(false);
      }
    } catch {
      this.subscribed.set(false);
    }
  }

  async promptAfterLoginIfNeeded(): Promise<void> {
    if (!this.isBrowser || this.promptedOnLogin) {
      return;
    }
    this.promptedOnLogin = true;
    this.supported.set(this.detectSupport());
    this.permission.set(this.detectPermission());

    if (!this.supported() || this.subscribed() || this.permission() === 'denied') {
      return;
    }

    await this.enablePush({ silentIfDismissed: true });
  }

  async enablePush(options: { silentIfDismissed?: boolean } = {}): Promise<boolean> {
    if (!this.supported()) {
      if (!options.silentIfDismissed) {
        this.toast.warning('Push notifications are not supported in this browser.', 'Not Supported');
      }
      return false;
    }

    this.busy.set(true);
    try {
      const vapid = await this.api.getVapidPublicKey();
      this.serverConfigured.set(vapid.configured && !!vapid.public_key);
      if (!vapid.configured || !vapid.public_key) {
        if (!options.silentIfDismissed) {
          this.toast.warning('Push notifications are not yet configured on the server.', 'Unavailable');
        }
        return false;
      }

      let currentPermission = this.detectPermission();
      if (currentPermission === 'default') {
        currentPermission = await Notification.requestPermission();
        this.permission.set(currentPermission);
      }
      if (currentPermission !== 'granted') {
        if (!options.silentIfDismissed) {
          this.toast.warning(
            'Notification permission was not granted. You can enable it in your browser site settings.',
            'Permission Required',
          );
        }
        return false;
      }

      const registration = await this.getServiceWorkerRegistration(true);
      if (!registration) {
        if (!options.silentIfDismissed) {
          this.toast.error('Service worker is not active in this browser session.', 'Push Error');
        }
        return false;
      }

      let subscription = await registration.pushManager.getSubscription();
      if (!subscription) {
        const applicationServerKey = this.urlBase64ToUint8Array(vapid.public_key);
        subscription = await registration.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: applicationServerKey.buffer as ArrayBuffer,
        });
      }

      await this.registerSubscriptionWithBackend(subscription);
      this.subscribed.set(true);
      if (!options.silentIfDismissed) {
        this.toast.success('Device push notifications are now enabled.', 'Push Enabled');
      }
      return true;
    } catch (error) {
      if (!options.silentIfDismissed) {
        const msg = error instanceof Error ? error.message : 'Unable to enable push notifications.';
        this.toast.error(msg, 'Push Setup Failed');
      }
      return false;
    } finally {
      this.busy.set(false);
    }
  }

  async disablePush(): Promise<void> {
    if (!this.isBrowser) {
      return;
    }
    this.busy.set(true);
    try {
      const deviceKey = this.getOrCreateDeviceKey();
      await this.api.revokeDevice(deviceKey).catch(() => undefined);

      const registration = await this.getServiceWorkerRegistration();
      const subscription = await registration?.pushManager.getSubscription();
      if (subscription) {
        await subscription.unsubscribe().catch(() => false);
      }
      this.subscribed.set(false);
      this.toast.info('Device push notifications have been turned off.', 'Push Disabled');
    } finally {
      this.busy.set(false);
    }
  }

  async revokeOnLogout(): Promise<void> {
    if (!this.isBrowser) {
      return;
    }
    try {
      const deviceKey = this.getExistingDeviceKey();
      if (deviceKey) {
        await this.api.revokeDevice(deviceKey).catch(() => undefined);
      }
      const registration = await this.getServiceWorkerRegistration();
      const subscription = await registration?.pushManager.getSubscription();
      if (subscription) {
        await subscription.unsubscribe().catch(() => false);
      }
    } catch {
      // Never block logout on push cleanup
    } finally {
      this.resetSessionState();
    }
  }

  async refreshNotifications(options: { silent?: boolean } = {}): Promise<void> {
    if (!this.isBrowser) {
      return;
    }
    if (!options.silent) {
      this.loadingNotifications.set(true);
    }
    this.notificationsError.set(null);
    try {
      const data = await this.api.listNotifications(1, 20);
      this.notifications.set(data.items);
      this.unreadCount.set(data.unread_count);
    } catch (error) {
      if (!options.silent) {
        this.notificationsError.set(
          error instanceof Error ? error.message : 'Could not load notifications.',
        );
      }
    } finally {
      if (!options.silent) {
        this.loadingNotifications.set(false);
      }
    }
  }

  async markAsRead(notificationId: number): Promise<void> {
    await this.api.markRead(notificationId);
    this.notifications.update((list) =>
      list.map((item) => (item.id === notificationId ? { ...item, is_read: 1 } : item)),
    );
    this.unreadCount.update((count) => Math.max(0, count - 1));
  }

  async markAllAsRead(): Promise<void> {
    await this.api.markAllRead();
    this.notifications.update((list) => list.map((item) => ({ ...item, is_read: 1 })));
    this.unreadCount.set(0);
    this.toast.success('All notifications marked as read.', 'Updated');
  }

  async loadPreferences(): Promise<void> {
    this.loadingPreferences.set(true);
    try {
      const items = await this.api.listPreferences();
      this.preferences.set(items);
    } catch (error) {
      this.toast.error(
        error instanceof Error ? error.message : 'Unable to load notification preferences.',
      );
    } finally {
      this.loadingPreferences.set(false);
    }
  }

  async updatePreference(
    notificationType: string,
    channel: 'PUSH' | 'IN_APP',
    isEnabled: boolean,
  ): Promise<void> {
    await this.api.savePreference({
      notification_type: notificationType,
      channel,
      is_enabled: isEnabled,
    });
    this.preferences.update((items) => {
      const idx = items.findIndex(
        (p) => p.notification_type === notificationType && p.channel === channel,
      );
      const next: NotificationPreferenceItem = {
        notification_type: notificationType,
        channel,
        is_enabled: isEnabled ? 1 : 0,
      };
      if (idx >= 0) {
        const copy = [...items];
        copy[idx] = { ...copy[idx], ...next };
        return copy;
      }
      return [...items, next];
    });
    this.toast.success('Notification preference saved.', 'Preferences');
  }

  private async registerSubscriptionWithBackend(subscription: PushSubscription): Promise<void> {
    const json = subscription.toJSON();
    const pushToken = JSON.stringify({
      endpoint: json.endpoint ?? subscription.endpoint,
      keys: {
        p256dh: json.keys?.['p256dh'] ?? '',
        auth: json.keys?.['auth'] ?? '',
      },
    });
    await this.api.registerDevice({
      device_key: this.getOrCreateDeviceKey(),
      push_token: pushToken,
      device_name: this.detectDeviceName(),
      device_type: 'WEB',
      platform: this.detectPlatform(),
    });
  }

  private bindServiceWorkerMessages(): void {
    if (!this.isBrowser || this.swMessageBound || !('serviceWorker' in navigator)) {
      return;
    }
    this.swMessageBound = true;
    navigator.serviceWorker.addEventListener('message', (event: MessageEvent) => {
      if (event.data?.type === 'BBG_PUSH_RECEIVED') {
        void this.refreshNotifications({ silent: true });
        this.pushReceived$.next(event.data.payload ?? {});
      }
    });
  }

  private async getServiceWorkerRegistration(
    registerIfMissing = false,
  ): Promise<ServiceWorkerRegistration | null> {
    if (!this.isBrowser || !('serviceWorker' in navigator)) {
      return null;
    }
    const existing = await navigator.serviceWorker.getRegistration();
    if (existing) {
      await existing.update().catch(() => undefined);
      return existing;
    }
    if (!registerIfMissing) {
      return null;
    }
    return navigator.serviceWorker.register('/sw.js');
  }

  private detectSupport(): boolean {
    if (!this.isBrowser) {
      return false;
    }
    return (
      'serviceWorker' in navigator &&
      'PushManager' in window &&
      'Notification' in window &&
      (window.isSecureContext || window.location.hostname === 'localhost')
    );
  }

  private detectPermission(): PushPermissionState {
    if (!this.isBrowser || !('Notification' in window)) {
      return 'unsupported';
    }
    return Notification.permission;
  }

  private getExistingDeviceKey(): string | null {
    try {
      return window.localStorage.getItem(DEVICE_KEY_STORAGE);
    } catch {
      return null;
    }
  }

  private getOrCreateDeviceKey(): string {
    const existing = this.getExistingDeviceKey();
    if (existing && existing.length >= 16) {
      return existing;
    }
    const generated =
      typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? `web-${crypto.randomUUID()}`
        : `web-${Date.now()}-${Math.random().toString(36).slice(2, 14)}`;
    try {
      window.localStorage.setItem(DEVICE_KEY_STORAGE, generated);
    } catch {
      // Ignore storage failures in private modes
    }
    return generated;
  }

  private detectDeviceName(): string {
    if (!this.isBrowser || typeof navigator === 'undefined') {
      return 'Web Browser';
    }
    const ua = navigator.userAgent || '';
    if (ua.includes('Edg/')) return 'Edge Browser';
    if (ua.includes('Chrome/')) return 'Chrome Browser';
    if (ua.includes('Firefox/')) return 'Firefox Browser';
    if (ua.includes('Safari/') && !ua.includes('Chrome/')) return 'Safari Browser';
    return 'Web Browser';
  }

  private detectPlatform(): string {
    if (!this.isBrowser || typeof navigator === 'undefined') {
      return 'WEB';
    }
    const ua = navigator.userAgent || '';
    if (/Android/i.test(ua)) return 'ANDROID_WEB';
    if (/iPhone|iPad|iPod/i.test(ua)) return 'IOS_WEB';
    if (/Mac/i.test(ua)) return 'MACOS_WEB';
    if (/Windows/i.test(ua)) return 'WINDOWS_WEB';
    if (/Linux/i.test(ua)) return 'LINUX_WEB';
    return 'WEB';
  }

  private urlBase64ToUint8Array(base64String: string): Uint8Array {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; i++) {
      outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
  }
}
