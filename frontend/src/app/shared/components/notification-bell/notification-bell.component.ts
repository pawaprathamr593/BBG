import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  HostListener,
  computed,
  effect,
  inject,
  signal,
} from '@angular/core';
import { Router } from '@angular/router';
import { AuthService } from '../../../core/auth/auth.service';
import { UserNotificationItem, WebPushService } from '../../../core/notifications';

interface PreferenceCategoryOption {
  type: string;
  label: string;
  mandatory?: boolean;
}

const PREFERENCE_CATEGORIES: readonly PreferenceCategoryOption[] = [
  { type: 'ENQUIRY_RECEIVED', label: 'New enquiries' },
  { type: 'ENQUIRY_MESSAGE', label: 'Enquiry messages' },
  { type: 'ORDER_CREATED', label: 'New orders' },
  { type: 'ORDER_STATUS', label: 'Order updates' },
  { type: 'BUSINESS_APPROVED', label: 'Business verification' },
  { type: 'SUBSCRIPTION_APPROVED', label: 'Subscriptions' },
  { type: 'TEAM_MEMBERSHIP', label: 'Team & workspace' },
  { type: 'ACCOUNT_SECURITY', label: 'Account security', mandatory: true },
];

@Component({
  selector: 'app-notification-bell',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './notification-bell.component.html',
  styleUrl: './notification-bell.component.scss',
})
export class NotificationBellComponent {
  protected readonly auth = inject(AuthService);
  protected readonly webPush = inject(WebPushService);
  private readonly router = inject(Router);
  private readonly hostEl = inject(ElementRef<HTMLElement>);

  protected readonly open = signal(false);
  protected readonly activeTab = signal<'feed' | 'settings'>('feed');
  protected readonly categories = PREFERENCE_CATEGORIES;
  protected readonly unreadBadge = computed(() => {
    const count = this.webPush.unreadCount();
    if (count <= 0) return '';
    return count > 99 ? '99+' : String(count);
  });

  constructor() {
    effect(() => {
      if (this.auth.isAuthenticated()) {
        void this.webPush.initForAuthenticatedSession();
      } else {
        this.open.set(false);
        this.webPush.resetSessionState();
      }
    });
  }

  protected togglePanel(event: MouseEvent): void {
    event.stopPropagation();
    const next = !this.open();
    this.open.set(next);
    if (next) {
      void this.webPush.refreshNotifications();
      if (this.activeTab() === 'settings') {
        void this.webPush.loadPreferences();
      }
    }
  }

  protected selectTab(tab: 'feed' | 'settings'): void {
    this.activeTab.set(tab);
    if (tab === 'settings') {
      void this.webPush.loadPreferences();
    }
  }

  protected async onNotificationClick(item: UserNotificationItem): Promise<void> {
    if (!Number(item.is_read)) {
      await this.webPush.markAsRead(item.id).catch(() => undefined);
    }
    this.open.set(false);
    const route = this.resolveNotificationRoute(item);
    if (route) {
      void this.router.navigateByUrl(route);
    }
  }

  protected isPreferenceEnabled(type: string, channel: 'PUSH' | 'IN_APP'): boolean {
    const match = this.webPush
      .preferences()
      .find((pref) => pref.notification_type === type && pref.channel === channel);
    if (!match) {
      return true;
    }
    return Boolean(Number(match.is_enabled));
  }

  protected async togglePreference(
    type: string,
    channel: 'PUSH' | 'IN_APP',
    event: Event,
  ): Promise<void> {
    const checked = (event.target as HTMLInputElement).checked;
    await this.webPush.updatePreference(type, channel, checked);
  }

  protected formatRelativeTime(isoDate: string): string {
    const parsed = Date.parse(isoDate.replace(' ', 'T') + (isoDate.includes('T') ? '' : 'Z'));
    if (Number.isNaN(parsed)) {
      return '';
    }
    const diffSec = Math.max(0, Math.floor((Date.now() - parsed) / 1000));
    if (diffSec < 60) return 'Just now';
    const diffMin = Math.floor(diffSec / 60);
    if (diffMin < 60) return `${diffMin}m ago`;
    const diffHr = Math.floor(diffMin / 60);
    if (diffHr < 24) return `${diffHr}h ago`;
    return `${Math.floor(diffHr / 24)}d ago`;
  }

  @HostListener('document:click', ['$event'])
  protected onDocumentClick(event: MouseEvent): void {
    if (!this.open()) return;
    if (!this.hostEl.nativeElement.contains(event.target as Node)) {
      this.open.set(false);
    }
  }

  @HostListener('document:keydown.escape')
  protected onEscape(): void {
    if (this.open()) {
      this.open.set(false);
    }
  }

  private resolveNotificationRoute(item: UserNotificationItem): string | null {
    switch (item.notification_type) {
      case 'BUSINESS_SUBMITTED':
        return '/admin/businesses';
      case 'SUBSCRIPTION_SUBMITTED':
        return '/admin/subscriptions';
      case 'BUSINESS_APPROVED':
      case 'BUSINESS_REJECTED':
      case 'TEAM_MEMBERSHIP':
      case 'TEAM_INVITATION':
        return '/workspace';
      case 'SUBSCRIPTION_APPROVED':
      case 'SUBSCRIPTION_REJECTED':
        return '/dashboard/subscription';
      case 'ENQUIRY_RECEIVED':
        return '/dashboard/enquiries';
      case 'ENQUIRY_MESSAGE':
      case 'ENQUIRY_STATUS':
        return item.tenant_id ? '/enquiries' : '/dashboard/enquiries';
      case 'ORDER_CREATED':
        return '/dashboard/orders';
      case 'ORDER_STATUS':
        return '/orders';
      default:
        return '/dashboard';
    }
  }
}
