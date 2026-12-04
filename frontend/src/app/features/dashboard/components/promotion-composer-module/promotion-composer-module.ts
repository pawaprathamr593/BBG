import { ChangeDetectionStrategy, Component, input, output, signal } from '@angular/core';
import {
  BlacklistDetectedItem,
  BlacklistMatchRange,
} from '../../../../core/blacklist/blacklist.models';
import { BlacklistHighlightFieldComponent } from '../../../../shared/components/blacklist-highlight-field/blacklist-highlight-field.component';
import { BlacklistSummaryComponent } from '../../../../shared/components/blacklist-summary/blacklist-summary.component';

@Component({
  selector: 'app-promotion-composer-module',
  standalone: true,
  imports: [BlacklistHighlightFieldComponent, BlacklistSummaryComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './promotion-composer-module.html',
  styleUrl: './promotion-composer-module.scss',
})
export class PromotionComposerModule {
  readonly isEditing = input(false);
  readonly title = input('');
  readonly content = input('');
  readonly validUntil = input('');
  readonly files = input<File[]>([]);
  readonly previews = input<Map<File, string>>(new Map());
  readonly existingMedia = input<Record<string, unknown>[]>([]);
  readonly stagedPrimaryIndex = input<number>(0);
  readonly busy = input(false);
  readonly progress = input(0);
  readonly error = input('');
  readonly canSubmit = input(false);
  readonly titleMatches = input<BlacklistMatchRange[]>([]);
  readonly contentMatches = input<BlacklistMatchRange[]>([]);
  readonly blacklistItems = input<BlacklistDetectedItem[]>([]);
  readonly brokenUrls = signal<Record<string, boolean>>({});

  readonly titleInput = output<Event>();
  readonly contentInput = output<Event>();
  readonly validUntilInput = output<Event>();
  readonly filesSelected = output<Event>();
  readonly dragOver = output<DragEvent>();
  readonly filesDropped = output<DragEvent>();
  readonly fileRemoved = output<number>();
  readonly existingMediaRemoved = output<Record<string, unknown>>();
  readonly existingMediaPrimary = output<Record<string, unknown>>();
  readonly stagedPrimaryChanged = output<number>();
  readonly cancel = output<void>();
  readonly submit = output<void>();

  protected onTitleChange(value: string): void {
    this.titleInput.emit({ target: { value } } as unknown as Event);
  }

  protected onContentChange(value: string): void {
    this.contentInput.emit({ target: { value } } as unknown as Event);
  }

  mediaLabel(mime: string): string {
    return mime.startsWith('image/')
      ? 'IMAGE'
      : mime.startsWith('video/')
        ? 'VIDEO'
        : mime.startsWith('audio/')
          ? 'AUDIO'
          : mime === 'application/pdf'
            ? 'PDF'
            : 'DOC';
  }

  fileSize(bytes: number): string {
    return bytes < 1024 * 1024
      ? `${Math.max(1, Math.round(bytes / 1024))} KB`
      : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  }

  isImage(urlOrPath?: string): boolean {
    if (!urlOrPath) return false;
    const clean = urlOrPath.split('?')[0].toLowerCase();
    return (
      clean.endsWith('.jpg') ||
      clean.endsWith('.jpeg') ||
      clean.endsWith('.png') ||
      clean.endsWith('.webp') ||
      clean.endsWith('.gif')
    );
  }

  isVideo(urlOrPath?: string): boolean {
    if (!urlOrPath) return false;
    const clean = urlOrPath.split('?')[0].toLowerCase();
    return clean.endsWith('.mp4') || clean.endsWith('.webm');
  }

  isAudio(urlOrPath?: string): boolean {
    if (!urlOrPath) return false;
    const clean = urlOrPath.split('?')[0].toLowerCase();
    return clean.endsWith('.mp3') || clean.endsWith('.wav') || clean.endsWith('.ogg');
  }

  getFileName(path?: unknown): string {
    if (typeof path !== 'string' || !path) return 'Media attachment';
    const clean = path.split('?')[0];
    const parts = clean.split('/');
    return parts[parts.length - 1] || 'Media attachment';
  }

  asStr(val: unknown): string {
    return typeof val === 'string' ? val : String(val ?? '');
  }

  markBroken(url: unknown): void {
    const key = this.asStr(url);
    if (!key) return;
    this.brokenUrls.update((prev) => ({ ...prev, [key]: true }));
  }

  isBroken(url: unknown): boolean {
    const key = this.asStr(url);
    return !key || Boolean(this.brokenUrls()[key]);
  }
}
