import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  ElementRef,
  OnInit,
  computed,
  effect,
  inject,
  input,
  signal,
  untracked,
  viewChild,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { Observable, Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import { ApiResponse } from '../../../../core/auth/auth.models';
import {
  EnquiryApiService,
  EnquiryDetail,
  EnquiryListItem,
  EnquiryMessage,
  EnquiryStatusFilter,
} from '../../../../core/enquiry/enquiry-api.service';
import { NotificationService } from '../../../../core/notifications/notification.service';
import { WebPushService } from '../../../../core/notifications/web-push.service';

interface MessageGroup {
  dateLabel: string;
  items: EnquiryMessage[];
}

@Component({
  selector: 'app-enquiry-inbox',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [FormsModule],
  templateUrl: './enquiry-inbox.component.html',
  styleUrl: './enquiry-inbox.component.scss',
})
export class EnquiryInboxComponent implements OnInit {
  private readonly enquiryApi = inject(EnquiryApiService);
  private readonly notifications = inject(NotificationService);
  private readonly webPush = inject(WebPushService);
  private readonly route = inject(ActivatedRoute);
  private readonly destroyRef = inject(DestroyRef);

  readonly tenantId = input<number | null>(null);
  readonly canReply = input<boolean>(true);
  readonly canClose = input<boolean>(false);

  private readonly messageScrollRef = viewChild<ElementRef<HTMLElement>>('messageScroll');
  private readonly searchInput$ = new Subject<string>();
  private eventSource: EventSource | null = null;
  private syncTimer: ReturnType<typeof setInterval> | null = null;

  readonly listLoading = signal(true);
  readonly listError = signal('');
  readonly enquiries = signal<EnquiryListItem[]>([]);
  readonly totalEnquiries = signal(0);
  readonly page = signal(1);
  readonly pageSize = 25;

  readonly statusFilter = signal<EnquiryStatusFilter>('ALL');
  readonly searchQuery = signal('');

  readonly selectedId = signal<number | null>(null);
  readonly detailLoading = signal(false);
  readonly detailError = signal('');
  readonly selectedEnquiry = signal<EnquiryDetail | null>(null);
  readonly messages = signal<EnquiryMessage[]>([]);
  readonly hasOlderMessages = signal(false);
  readonly loadingOlder = signal(false);

  readonly draftMessage = signal('');
  readonly sending = signal(false);
  readonly statusUpdating = signal(false);
  readonly connectionState = signal<'live' | 'reconnecting' | 'idle'>('idle');

  readonly filterOptions: ReadonlyArray<{ key: EnquiryStatusFilter; label: string }> = [
    { key: 'ALL', label: 'All' },
    { key: 'UNREAD', label: 'Unread' },
    { key: 'PENDING', label: 'New' },
    { key: 'RESPONDED', label: 'Replied' },
    { key: 'CLOSED', label: 'Closed' },
  ];

  readonly isTenantMode = computed(() => (this.tenantId() ?? 0) > 0);
  readonly viewerSenderType = computed<'TENANT' | 'CUSTOMER'>(() =>
    this.isTenantMode() ? 'TENANT' : 'CUSTOMER',
  );
  readonly hasMoreList = computed(() => this.enquiries().length < this.totalEnquiries());

  readonly groupedMessages = computed<MessageGroup[]>(() => {
    const groups: MessageGroup[] = [];
    for (const msg of this.messages()) {
      const label = this.formatDateSeparator(msg.sent_on);
      const last = groups[groups.length - 1];
      if (!last || last.dateLabel !== label) {
        groups.push({ dateLabel: label, items: [msg] });
      } else {
        last.items.push(msg);
      }
    }
    return groups;
  });

  constructor() {
    effect(() => {
      // Reload inbox only when tenant context changes
      const tId = this.tenantId();
      void tId;
      untracked(() => {
        this.page.set(1);
        this.selectedId.set(null);
        this.selectedEnquiry.set(null);
        this.messages.set([]);
        this.closeStream();
        this.loadEnquiries(true);
      });
    });

    this.searchInput$
      .pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed(this.destroyRef))
      .subscribe((term) => {
        this.searchQuery.set(term);
        this.page.set(1);
        this.loadEnquiries(true);
      });

    this.webPush.pushReceived$
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((payload) => {
        const type = payload.notification_type ?? '';
        if (type === 'ENQUIRY_RECEIVED' || type === 'ENQUIRY_MESSAGE' || type === 'ENQUIRY_STATUS') {
          this.loadEnquiries(false);
          this.syncUpdatesNow();
        }
      });

    this.destroyRef.onDestroy(() => {
      this.closeStream();
    });
  }

  ngOnInit(): void {
    const paramId = Number(this.route.snapshot.queryParamMap.get('enquiryId') ?? 0);
    if (Number.isInteger(paramId) && paramId > 0) {
      this.selectEnquiry(paramId);
    }
  }

  onSearchChange(value: string): void {
    this.searchInput$.next(value);
  }

  setFilter(filter: EnquiryStatusFilter): void {
    if (this.statusFilter() === filter) return;
    this.statusFilter.set(filter);
    this.page.set(1);
    this.loadEnquiries(true);
  }

  loadMoreList(): void {
    if (!this.hasMoreList() || this.listLoading()) return;
    this.page.update((p) => p + 1);
    this.loadEnquiries(false);
  }

  loadEnquiries(reset: boolean): void {
    if (reset) {
      this.listLoading.set(true);
      this.listError.set('');
    }
    const tId = this.tenantId();
    const obs =
      tId && tId > 0
        ? this.enquiryApi.listTenantEnquiries(tId, {
            page: this.page(),
            page_size: this.pageSize,
            status_filter: this.statusFilter(),
            search: this.searchQuery(),
          })
        : this.enquiryApi.listMyEnquiries({
            page: this.page(),
            page_size: this.pageSize,
            status_filter: this.statusFilter(),
            search: this.searchQuery(),
          });

    obs.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (res) => {
        this.listLoading.set(false);
        if (res.status === 'SUCCESS' && !Array.isArray(res.data)) {
          const items = res.data.items ?? [];
          this.totalEnquiries.set(res.data.pagination?.total ?? items.length);
          if (reset) {
            this.enquiries.set(items);
          } else {
            this.enquiries.update((existing) => {
              const seen = new Set(existing.map((e) => e.id));
              return [...existing, ...items.filter((e) => !seen.has(e.id))];
            });
          }
        } else {
          this.listError.set(res.msgArr?.[0] ?? 'Unable to load enquiries.');
        }
      },
      error: () => {
        this.listLoading.set(false);
        this.listError.set('Unable to load enquiries right now.');
      },
    });
  }

  selectEnquiry(enquiryId: number): void {
    if (this.selectedId() === enquiryId && this.selectedEnquiry()) return;
    this.selectedId.set(enquiryId);
    this.detailLoading.set(true);
    this.detailError.set('');
    this.messages.set([]);
    this.closeStream();

    const tId = this.tenantId();
    const obs =
      tId && tId > 0
        ? this.enquiryApi.getTenantEnquiry(tId, enquiryId)
        : this.enquiryApi.getMyEnquiry(enquiryId);

    obs.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (res) => {
        this.detailLoading.set(false);
        if (res.status === 'SUCCESS' && !Array.isArray(res.data)) {
          this.selectedEnquiry.set(res.data.enquiry);
          const msgs = (res.data.messages ?? []).map((m) => ({ ...m, id: Number(m.id) }));
          this.messages.set(msgs);
          this.hasOlderMessages.set(msgs.length >= 100);
          this.markConversationRead(msgs);
          this.scrollToBottom();
          const lastId = msgs.length ? msgs[msgs.length - 1].id : 0;
          this.openRealtimeStream(enquiryId, lastId);
        } else {
          this.detailError.set(res.msgArr?.[0] ?? 'Unable to load conversation.');
        }
      },
      error: () => {
        this.detailLoading.set(false);
        this.detailError.set('Unable to load conversation.');
      },
    });
  }

  clearSelection(): void {
    this.selectedId.set(null);
    this.selectedEnquiry.set(null);
    this.messages.set([]);
    this.closeStream();
  }

  loadOlderMessages(): void {
    const enquiry = this.selectedEnquiry();
    const first = this.messages()[0];
    if (!enquiry || !first || this.loadingOlder()) return;
    this.loadingOlder.set(true);
    const tId = this.tenantId();
    const obs =
      tId && tId > 0
        ? this.enquiryApi.getTenantEnquiry(tId, enquiry.id, { before_message_id: first.id })
        : this.enquiryApi.getMyEnquiry(enquiry.id, { before_message_id: first.id });

    obs.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (res) => {
        this.loadingOlder.set(false);
        if (res.status === 'SUCCESS' && !Array.isArray(res.data)) {
          const older = (res.data.messages ?? []).map((m) => ({ ...m, id: Number(m.id) }));
          this.hasOlderMessages.set(older.length >= 100);
          if (older.length) {
            this.messages.update((curr) => {
              const seen = new Set(curr.map((m) => Number(m.id)));
              return [...older.filter((m) => !seen.has(m.id)), ...curr];
            });
          }
        }
      },
      error: () => this.loadingOlder.set(false),
    });
  }

  onComposerKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      this.sendMessage();
    }
  }

  sendMessage(): void {
    const enquiry = this.selectedEnquiry();
    const text = this.draftMessage().trim();
    if (!enquiry || !text || this.sending() || enquiry.enquiry_status === 'CLOSED') {
      return;
    }

    this.sending.set(true);
    const tId = this.tenantId();
    const tempId = -Date.now();
    const optimistic: EnquiryMessage = {
      id: tempId,
      enquiry_id: enquiry.id,
      sender_user_id: null,
      sender_type: this.viewerSenderType(),
      sender_name: 'You',
      message: text,
      sent_on: new Date().toISOString(),
      localStatus: 'SENDING',
    };

    this.messages.update((curr) => [...curr, optimistic]);
    this.draftMessage.set('');
    this.scrollToBottom();

    const obs: Observable<ApiResponse<{ id?: number; enquiry_id?: number; message_id?: number }>> =
      tId && tId > 0
        ? this.enquiryApi.respondToEnquiry(tId, enquiry.id, text)
        : this.enquiryApi.replyToMyEnquiry(enquiry.id, text);

    obs.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (res) => {
        this.sending.set(false);
        if (res.status === 'SUCCESS' && !Array.isArray(res.data)) {
          const serverId = Number(res.data.message_id ?? Math.abs(tempId));
          this.messages.update((curr) => {
            if (curr.some((m) => Number(m.id) === serverId)) {
              return curr.filter((m) => m.id !== tempId);
            }
            return curr.map((m) =>
              m.id === tempId ? { ...m, id: serverId, localStatus: undefined } : m,
            );
          });
          if (tId && tId > 0) {
            this.selectedEnquiry.update((e) => (e ? { ...e, enquiry_status: 'RESPONDED' } : e));
          }
          this.updateListPreview(enquiry.id, text, this.viewerSenderType());
        } else {
          this.messages.update((curr) =>
            curr.map((m) => (m.id === tempId ? { ...m, localStatus: 'FAILED' } : m)),
          );
          this.notifications.error(res.msgArr?.[0] ?? 'Failed to send message.');
        }
      },
      error: () => {
        this.sending.set(false);
        this.messages.update((curr) =>
          curr.map((m) => (m.id === tempId ? { ...m, localStatus: 'FAILED' } : m)),
        );
        this.notifications.error('Network error while sending message.');
      },
    });
  }

  closeOrReopenEnquiry(): void {
    const enquiry = this.selectedEnquiry();
    const tId = this.tenantId();
    if (!enquiry || !tId || this.statusUpdating()) return;
    this.statusUpdating.set(true);
    const isClosed = enquiry.enquiry_status === 'CLOSED';
    const obs = isClosed
      ? this.enquiryApi.reopenEnquiry(tId, enquiry.id)
      : this.enquiryApi.closeEnquiry(tId, enquiry.id);

    obs.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (res) => {
        this.statusUpdating.set(false);
        if (res.status === 'SUCCESS') {
          const nextStatus = isClosed ? 'PENDING' : 'CLOSED';
          this.selectedEnquiry.update((e) => (e ? { ...e, enquiry_status: nextStatus } : e));
          this.enquiries.update((list) =>
            list.map((item) =>
              item.id === enquiry.id ? { ...item, enquiry_status: nextStatus } : item,
            ),
          );
          this.notifications.success(isClosed ? 'Enquiry reopened.' : 'Enquiry closed.');
        } else {
          this.notifications.error(res.msgArr?.[0] ?? 'Unable to update enquiry status.');
        }
      },
      error: () => {
        this.statusUpdating.set(false);
        this.notifications.error('Unable to update enquiry status.');
      },
    });
  }

  isOutgoing(msg: EnquiryMessage): boolean {
    return msg.sender_type === this.viewerSenderType();
  }

  isMessageReadByOther(msg: EnquiryMessage): boolean {
    const enquiry = this.selectedEnquiry();
    if (!enquiry || !this.isOutgoing(msg) || msg.id <= 0) return false;
    const otherCursor = this.isTenantMode()
      ? (enquiry.customer_last_read_msg_id ?? 0)
      : (enquiry.tenant_last_read_msg_id ?? 0);
    return otherCursor >= msg.id;
  }

  initialsFor(name: string | null | undefined): string {
    const clean = (name ?? '').trim();
    if (!clean) return 'BB';
    const parts = clean.split(/\s+/).slice(0, 2);
    return parts.map((p) => p[0]?.toUpperCase() ?? '').join('') || 'BB';
  }

  statusLabel(status: string): string {
    switch (status) {
      case 'PENDING':
        return 'New';
      case 'RESPONDED':
        return 'Replied';
      case 'CLOSED':
        return 'Closed';
      default:
        return status;
    }
  }

  formatTime(iso: string | null | undefined): string {
    if (!iso) return '';
    const d = new Date(iso.replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  private formatDateSeparator(iso: string): string {
    const d = new Date(iso.replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return 'Recent';
    const today = new Date();
    if (d.toDateString() === today.toDateString()) return 'Today';
    const yesterday = new Date(today);
    yesterday.setDate(today.getDate() - 1);
    if (d.toDateString() === yesterday.toDateString()) return 'Yesterday';
    return d.toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
  }

  private openRealtimeStream(enquiryId: number, lastMessageId: number): void {
    this.closeStream();
    if (typeof EventSource !== 'undefined') {
      const url = this.enquiryApi.buildStreamUrl(enquiryId, lastMessageId, this.tenantId());
      const source = new EventSource(url, { withCredentials: true });
      this.eventSource = source;
      this.connectionState.set('live');

      source.addEventListener('connected', (ev: MessageEvent) => {
        this.connectionState.set('live');
        try {
          const payload = JSON.parse(String(ev.data)) as {
            enquiry_status?: 'PENDING' | 'RESPONDED' | 'CLOSED';
            customer_last_read_msg_id?: number | null;
            tenant_last_read_msg_id?: number | null;
          };
          this.applyReadAndStatusUpdate(payload);
        } catch {
          // Ignore malformed heartbeat
        }
      });

      source.addEventListener('enquiry_update', (ev: MessageEvent) => {
        this.connectionState.set('live');
        try {
          const payload = JSON.parse(String(ev.data)) as {
            enquiry_status?: 'PENDING' | 'RESPONDED' | 'CLOSED';
            customer_last_read_msg_id?: number | null;
            tenant_last_read_msg_id?: number | null;
            messages?: EnquiryMessage[];
          };
          this.applyReadAndStatusUpdate(payload);
          if (payload.messages?.length) {
            this.appendIncomingMessages(payload.messages);
          }
        } catch {
          // Ignore parse error
        }
      });

      source.onerror = () => {
        this.connectionState.set('reconnecting');
      };
    } else {
      // Fallback cursor sync if EventSource is unavailable
      this.syncTimer = setInterval(() => this.syncUpdatesNow(), 4000);
    }
  }

  private syncUpdatesNow(): void {
    const enquiry = this.selectedEnquiry();
    if (!enquiry) return;
    const realMsgs = this.messages().filter((m) => m.id > 0);
    const lastId = realMsgs.length ? realMsgs[realMsgs.length - 1].id : 0;
    this.enquiryApi
      .getUpdates(enquiry.id, lastId, this.tenantId())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (res) => {
          if (res.status === 'SUCCESS' && !Array.isArray(res.data)) {
            this.applyReadAndStatusUpdate(res.data);
            if (res.data.messages?.length) {
              this.appendIncomingMessages(res.data.messages);
            }
          }
        },
      });
  }

  private applyReadAndStatusUpdate(payload: {
    enquiry_status?: 'PENDING' | 'RESPONDED' | 'CLOSED';
    customer_last_read_msg_id?: number | null;
    tenant_last_read_msg_id?: number | null;
  }): void {
    this.selectedEnquiry.update((e) =>
      e
        ? {
            ...e,
            enquiry_status: payload.enquiry_status ?? e.enquiry_status,
            customer_last_read_msg_id:
              payload.customer_last_read_msg_id ?? e.customer_last_read_msg_id,
            tenant_last_read_msg_id:
              payload.tenant_last_read_msg_id ?? e.tenant_last_read_msg_id,
          }
        : e,
    );
  }

  private appendIncomingMessages(incoming: EnquiryMessage[]): void {
    let added = false;
    const normalized = incoming.map((m) => ({ ...m, id: Number(m.id) }));
    this.messages.update((curr) => {
      const seen = new Set(curr.filter((m) => Number(m.id) > 0).map((m) => Number(m.id)));
      const fresh = normalized.filter((m) => m.id > 0 && !seen.has(m.id));
      if (!fresh.length) return curr;
      added = true;
      const incomingSignatures = new Set(fresh.map((m) => `${m.sender_type}:${m.message.trim()}`));
      const kept = curr.filter(
        (m) =>
          Number(m.id) > 0 ||
          m.localStatus === 'FAILED' ||
          (m.localStatus === 'SENDING' &&
            !incomingSignatures.has(`${m.sender_type}:${m.message.trim()}`)),
      );
      return [...kept, ...fresh];
    });
    if (added) {
      const latest = normalized[normalized.length - 1];
      this.updateListPreview(Number(latest.enquiry_id), latest.message, latest.sender_type);
      this.markConversationRead(normalized);
      this.scrollToBottom();
    }
  }

  private markConversationRead(msgs: EnquiryMessage[]): void {
    const enquiry = this.selectedEnquiry();
    if (!enquiry || !msgs.length) return;
    const realMsgs = msgs.filter((m) => m.id > 0);
    if (!realMsgs.length) return;
    const maxId = realMsgs[realMsgs.length - 1].id;
    this.enquiryApi
      .markRead(enquiry.id, maxId, this.tenantId())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.enquiries.update((list) =>
            list.map((item) => (item.id === enquiry.id ? { ...item, unread_count: 0 } : item)),
          );
        },
      });
  }

  private updateListPreview(
    enquiryId: number,
    message: string,
    senderType: 'CUSTOMER' | 'TENANT',
  ): void {
    this.enquiries.update((list) =>
      list.map((item) =>
        item.id === enquiryId
          ? {
              ...item,
              last_message: message,
              last_message_on: new Date().toISOString(),
              last_sender_type: senderType,
            }
          : item,
      ),
    );
  }

  private scrollToBottom(): void {
    setTimeout(() => {
      const el = this.messageScrollRef()?.nativeElement;
      if (el) {
        el.scrollTop = el.scrollHeight;
      }
    }, 30);
  }

  private closeStream(): void {
    if (this.eventSource) {
      this.eventSource.close();
      this.eventSource = null;
    }
    if (this.syncTimer) {
      clearInterval(this.syncTimer);
      this.syncTimer = null;
    }
    this.connectionState.set('idle');
  }
}
