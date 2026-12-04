import { computed, signal } from '@angular/core';
import { BlacklistApiService } from './blacklist-api.service';
import {
  BlacklistDetectedItem,
  BlacklistMatchRange,
  BlacklistTextSegment,
  BlacklistValidationResult,
} from './blacklist.models';

export class BlacklistFormChecker {
  readonly checking = signal(false);
  readonly result = signal<BlacklistValidationResult>({ valid: true, errors: {} });
  readonly hasErrors = computed(() => !this.result().valid);

  readonly detectedItems = computed<BlacklistDetectedItem[]>(() => {
    const errors = this.result().errors ?? {};
    const list: BlacklistDetectedItem[] = [];
    for (const [field, err] of Object.entries(errors)) {
      const label = this.fieldLabels[field] ?? field;
      for (const term of err.detected_terms ?? []) {
        list.push({
          field,
          fieldLabel: label,
          term,
          matches: (err.matches ?? []).filter((m) => m.term === term),
        });
      }
    }
    return list;
  });

  private timer: ReturnType<typeof setTimeout> | null = null;
  private seq = 0;

  constructor(
    private readonly api: BlacklistApiService,
    private readonly fieldLabels: Record<string, string>,
  ) {}

  scheduleCheck(fields: Record<string, string | null | undefined>, delayMs = 280): void {
    if (this.timer !== null) {
      clearTimeout(this.timer);
    }
    const nonEmpty = Object.values(fields).some((v) => typeof v === 'string' && v.trim().length > 0);
    if (!nonEmpty) {
      this.seq++;
      this.checking.set(false);
      this.result.set({ valid: true, errors: {} });
      return;
    }

    this.timer = setTimeout(() => {
      void this.checkNow(fields);
    }, delayMs);
  }

  async checkNow(fields: Record<string, string | null | undefined>): Promise<BlacklistValidationResult> {
    const requestSeq = ++this.seq;
    this.checking.set(true);
    try {
      const res = await this.api.validateFields(fields);
      if (requestSeq === this.seq) {
        this.result.set(res);
      }
      return res;
    } catch {
      return { valid: true, errors: {} };
    } finally {
      if (requestSeq === this.seq) {
        this.checking.set(false);
      }
    }
  }

  applyServerError(error: unknown): boolean {
    const parsed = this.api.extractBlacklistError(error);
    if (!parsed) {
      return false;
    }
    this.result.set(parsed);
    return true;
  }

  matchesFor(field: string): BlacklistMatchRange[] {
    return this.result().errors?.[field]?.matches ?? [];
  }

  segmentsFor(field: string, value: string): BlacklistTextSegment[] {
    const matches = this.matchesFor(field);
    if (!value || matches.length === 0) {
      return value ? [{ text: value, highlighted: false }] : [];
    }

    const chars = Array.from(value);
    const segments: BlacklistTextSegment[] = [];
    let cursor = 0;

    for (const match of matches) {
      const start = Math.max(cursor, Math.min(chars.length, match.start));
      const end = Math.max(start, Math.min(chars.length, match.end));
      if (start > cursor) {
        segments.push({ text: chars.slice(cursor, start).join(''), highlighted: false });
      }
      if (end > start) {
        segments.push({
          text: chars.slice(start, end).join(''),
          highlighted: true,
          term: match.term,
        });
      }
      cursor = end;
    }

    if (cursor < chars.length) {
      segments.push({ text: chars.slice(cursor).join(''), highlighted: false });
    }
    return segments;
  }

  reset(): void {
    if (this.timer !== null) {
      clearTimeout(this.timer);
      this.timer = null;
    }
    this.seq++;
    this.checking.set(false);
    this.result.set({ valid: true, errors: {} });
  }
}
