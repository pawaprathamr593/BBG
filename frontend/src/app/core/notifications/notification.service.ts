import { DestroyRef, Injectable, computed, inject, signal } from '@angular/core';
import {
  TOAST_DURATIONS_MS,
  ToastOptions,
  ToastRecord,
  ToastType,
} from './notification.models';

const TICK_INTERVAL_MS = 50;
const LEAVE_ANIMATION_MS = 180;
const DESKTOP_MAX_VISIBLE = 5;
const MOBILE_MAX_VISIBLE = 3;
const MOBILE_BREAKPOINT_PX = 640;

const DEFAULT_TITLES: Readonly<Record<ToastType, string>> = {
  success: 'Success',
  error: 'Error',
  warning: 'Attention',
  info: 'Information',
};

@Injectable({ providedIn: 'root' })
export class NotificationService {
  private readonly destroyRef = inject(DestroyRef);

  private readonly _visible = signal<ToastRecord[]>([]);
  private readonly _queue = signal<ToastRecord[]>([]);
  private readonly _maxVisible = signal<number>(this.computeMaxVisible());

  readonly toasts = this._visible.asReadonly();
  readonly queuedCount = computed<number>(() => this._queue().length);
  readonly maxVisible = this._maxVisible.asReadonly();

  private tickerId: ReturnType<typeof setInterval> | null = null;
  private lastTickAt = 0;
  private seq = 0;
  private readonly recentDedupeTimestamps = new Map<string, number>();

  constructor() {
    if (typeof window !== 'undefined') {
      const onResize = () => {
        const nextMax = this.computeMaxVisible();
        if (nextMax !== this._maxVisible()) {
          this._maxVisible.set(nextMax);
          this.rebalanceQueue();
        }
      };
      window.addEventListener('resize', onResize, { passive: true });
      this.destroyRef.onDestroy(() => {
        window.removeEventListener('resize', onResize);
      });
    }

    this.destroyRef.onDestroy(() => {
      this.stopTicker();
    });
  }

  success(message: string, title?: string, options?: Omit<ToastOptions, 'title'>): string {
    return this.show('success', message, { ...options, title: title ?? DEFAULT_TITLES.success });
  }

  error(message: string, title?: string, options?: Omit<ToastOptions, 'title'>): string {
    return this.show('error', message, { ...options, title: title ?? DEFAULT_TITLES.error });
  }

  warning(message: string, title?: string, options?: Omit<ToastOptions, 'title'>): string {
    return this.show('warning', message, { ...options, title: title ?? DEFAULT_TITLES.warning });
  }

  info(message: string, title?: string, options?: Omit<ToastOptions, 'title'>): string {
    return this.show('info', message, { ...options, title: title ?? DEFAULT_TITLES.info });
  }

  fromApiError(err: unknown, fallbackMessage = 'Something went wrong.', title = 'Error'): string {
    const raw = err instanceof Error ? err.message : typeof err === 'string' ? err : fallbackMessage;
    const sanitized = this.sanitizeMessage(raw, fallbackMessage);
    return this.error(sanitized, title);
  }

  show(type: ToastType, message: string, options: ToastOptions = {}): string {
    const cleanMessage = this.sanitizeMessage(message, 'Notification');
    const cleanTitle = this.sanitizeMessage(options.title ?? DEFAULT_TITLES[type], DEFAULT_TITLES[type]);
    const durationMs =
      typeof options.durationMs === 'number' && options.durationMs > 0
        ? options.durationMs
        : TOAST_DURATIONS_MS[type];
    const dedupeKey = options.dedupeKey ?? `${type}::${cleanTitle}::${cleanMessage}`;

    // Suppress duplicate active, queued, or very recently shown identical notifications
    const now = Date.now();
    const existingVisible = this._visible().find((t) => !t.leaving && t.dedupeKey === dedupeKey);
    if (existingVisible) {
      return existingVisible.id;
    }
    const existingQueued = this._queue().find((t) => t.dedupeKey === dedupeKey);
    if (existingQueued) {
      return existingQueued.id;
    }
    const lastShown = this.recentDedupeTimestamps.get(dedupeKey);
    if (lastShown !== undefined && now - lastShown < 1200) {
      return '';
    }
    this.recentDedupeTimestamps.set(dedupeKey, now);

    const id = `bbg-toast-${++this.seq}`;
    const record: ToastRecord = {
      id,
      type,
      title: cleanTitle,
      message: cleanMessage,
      durationMs,
      remainingMs: durationMs,
      progressPercent: 100,
      paused: false,
      manuallyPaused: false,
      collapsed: options.collapsed ?? false,
      leaving: false,
      createdAt: Date.now(),
      dedupeKey,
      action: options.action,
    };

    const activeCount = this._visible().filter((t) => !t.leaving).length;
    if (activeCount < this._maxVisible()) {
      this._visible.update((list) => [record, ...list]);
      this.ensureTicker();
    } else {
      this._queue.update((q) => [...q, record]);
    }

    return id;
  }

  pause(id: string, manual = true): void {
    this._visible.update((list) =>
      list.map((t) =>
        t.id === id ? { ...t, paused: true, manuallyPaused: manual ? true : t.manuallyPaused } : t,
      ),
    );
  }

  resume(id: string, fromManual = true): void {
    this._visible.update((list) =>
      list.map((t) => {
        if (t.id !== id) return t;
        if (!fromManual && t.manuallyPaused) return t;
        return { ...t, paused: false, manuallyPaused: false };
      }),
    );
  }

  togglePause(id: string): void {
    const target = this._visible().find((t) => t.id === id);
    if (!target) return;
    if (target.paused) {
      this.resume(id, true);
    } else {
      this.pause(id, true);
    }
  }

  setHovering(id: string, hovering: boolean): void {
    if (hovering) {
      this.pause(id, false);
    } else {
      this.resume(id, false);
    }
  }

  toggleCollapse(id: string): void {
    this._visible.update((list) =>
      list.map((t) => (t.id === id ? { ...t, collapsed: !t.collapsed } : t)),
    );
  }

  dismiss(id: string): void {
    const target = this._visible().find((t) => t.id === id);
    if (!target || target.leaving) return;

    this._visible.update((list) => list.map((t) => (t.id === id ? { ...t, leaving: true } : t)));
    setTimeout(() => {
      this._visible.update((list) => list.filter((t) => t.id !== id));
      this.promoteFromQueue();
      if (this._visible().length === 0) {
        this.stopTicker();
      }
    }, LEAVE_ANIMATION_MS);
  }

  clearAll(): void {
    this._queue.set([]);
    this._visible.set([]);
    this.stopTicker();
  }

  private computeMaxVisible(): number {
    if (typeof window === 'undefined') return DESKTOP_MAX_VISIBLE;
    return window.innerWidth <= MOBILE_BREAKPOINT_PX ? MOBILE_MAX_VISIBLE : DESKTOP_MAX_VISIBLE;
  }

  private promoteFromQueue(): void {
    const max = this._maxVisible();
    const activeCount = this._visible().filter((t) => !t.leaving).length;
    if (activeCount >= max) return;

    const slots = max - activeCount;
    const queued = this._queue();
    if (queued.length === 0) return;

    const toPromote = queued.slice(0, slots);
    this._queue.set(queued.slice(slots));
    this._visible.update((list) => [...toPromote, ...list]);
    this.ensureTicker();
  }

  private rebalanceQueue(): void {
    const max = this._maxVisible();
    const visible = this._visible();
    const active = visible.filter((t) => !t.leaving);
    if (active.length > max) {
      const keep = active.slice(0, max);
      const overflow = active.slice(max);
      const leaving = visible.filter((t) => t.leaving);
      this._visible.set([...keep, ...leaving]);
      this._queue.update((q) => [...overflow, ...q]);
    } else if (active.length < max) {
      this.promoteFromQueue();
    }
  }

  private ensureTicker(): void {
    if (this.tickerId !== null) return;
    this.lastTickAt = Date.now();
    this.tickerId = setInterval(() => this.tick(), TICK_INTERVAL_MS);
  }

  private stopTicker(): void {
    if (this.tickerId !== null) {
      clearInterval(this.tickerId);
      this.tickerId = null;
    }
  }

  private tick(): void {
    const now = Date.now();
    const elapsed = Math.max(0, now - this.lastTickAt);
    this.lastTickAt = now;

    const expiredIds: string[] = [];
    this._visible.update((list) =>
      list.map((t) => {
        if (t.leaving || t.paused) return t;
        const nextRemaining = Math.max(0, t.remainingMs - elapsed);
        const progressPercent = t.durationMs > 0 ? Math.max(0, (nextRemaining / t.durationMs) * 100) : 0;
        if (nextRemaining <= 0) {
          expiredIds.push(t.id);
        }
        return { ...t, remainingMs: nextRemaining, progressPercent };
      }),
    );

    for (const id of expiredIds) {
      this.dismiss(id);
    }
  }

  private sanitizeMessage(input: string, fallback: string): string {
    const trimmed = String(input ?? '').trim();
    if (!trimmed) return fallback;
    if (/Http failure response for .*: 0 Unknown Error/i.test(trimmed)) {
      return 'Network connection issue. Please check your connection and try again.';
    }
    if (/\b(SQLSTATE\[|PDOException|Stack trace:|Uncaught\s+\w+Exception)\b/i.test(trimmed)) {
      return fallback;
    }
    // Strip bearer tokens, JWTs, or filesystem paths if ever leaked into an error string
    return trimmed
      .replace(/Bearer\s+[A-Za-z0-9\-._~+/]+=*/gi, 'Bearer [redacted]')
      .replace(/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/g, '[redacted-token]')
      .replace(/(?:\/Users\/|\/var\/www\/|\/app\/src\/)[^\s:]+/g, '[internal-path]')
      .slice(0, 320);
  }
}
