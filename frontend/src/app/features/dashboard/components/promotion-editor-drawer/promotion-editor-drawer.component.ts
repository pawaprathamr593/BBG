import { HttpClient, HttpHeaders } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  effect,
  inject,
  input,
  output,
  signal,
  untracked,
} from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../../../../core/auth/auth.service';
import { API_BASE_URL } from '../../../../core/config/api-base-url';
import { BlacklistApiService } from '../../../../core/blacklist/blacklist-api.service';
import { BlacklistFormChecker } from '../../../../core/blacklist/blacklist-field-checker';
import { NotificationService } from '../../../../core/notifications';
import { S3UploadService } from '../../../../core/storage/s3-upload.service';
import { WorkspaceDrawer } from '../../../../shared/workspace-drawer/workspace-drawer';
import { PromotionComposerModule } from '../promotion-composer-module/promotion-composer-module';

interface PromotionApiResponse<T> {
  status: 'SUCCESS' | 'FAILED' | 'EXCEPTION';
  msgArr?: string[];
  data?: T | [];
}

@Component({
  selector: 'app-promotion-editor-drawer',
  standalone: true,
  imports: [WorkspaceDrawer, PromotionComposerModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './promotion-editor-drawer.component.html',
})
export class PromotionEditorDrawerComponent {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = inject(API_BASE_URL);
  private readonly auth = inject(AuthService);
  private readonly s3Upload = inject(S3UploadService);
  private readonly notifications = inject(NotificationService);
  private readonly blacklistApi = inject(BlacklistApiService);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly blacklist = new BlacklistFormChecker(this.blacklistApi, {
    post_title: 'Post title',
    post_content: 'Post content',
  });

  readonly open = input(false);
  readonly tenantId = input<number | null>(null);
  readonly promotionId = input<number | null>(null);
  readonly canUpdate = input(false);

  readonly closed = output<void>();
  readonly saved = output<{ promotionId: number }>();

  readonly loading = signal(false);
  readonly promotionTitle = signal('');
  readonly promotionContent = signal('');
  readonly promotionValidUntil = signal('');
  readonly originalPromotionValidUntil = signal('');
  readonly publicationStatus = signal<'DRAFT' | 'PUBLISHED'>('DRAFT');
  readonly promotionFiles = signal<File[]>([]);
  readonly promotionMediaPreviews = signal<Map<File, string>>(new Map());
  readonly existingPromotionMedia = signal<Record<string, unknown>[]>([]);
  readonly stagedPromotionPrimaryIndex = signal<number>(-1);
  readonly promotionMediaBusy = signal(false);
  readonly promotionUploadProgress = signal(0);
  readonly promotionError = signal('');

  private loadSequence = 0;

  constructor() {
    this.destroyRef.onDestroy(() => this.clearPromotionPreviews());

    effect(() => {
      const isOpen = this.open();
      const tenantId = this.tenantId();
      const promotionId = this.promotionId();
      untracked(() => {
        if (!isOpen) {
          this.loadSequence += 1;
          return;
        }
        if (!tenantId || !promotionId) {
          this.promotionError.set('Business and promotion context are required.');
          return;
        }
        void this.loadPromotion(tenantId, promotionId);
      });
    });
  }

  private async post<T>(
    path: string,
    actionType: string,
    actionData: Record<string, unknown>,
  ): Promise<T> {
    const headers = new HttpHeaders({
      Authorization: `Bearer ${this.auth.accessToken() ?? ''}`,
    });
    const response = await firstValueFrom(
      this.http.post<PromotionApiResponse<T>>(
        `${this.apiBaseUrl}${path}`,
        { promotionParam: { actionType, actionData } },
        { headers },
      ),
    );
    if (response.status !== 'SUCCESS' || response.data === undefined || Array.isArray(response.data)) {
      throw new Error(
        response.msgArr?.join(' ') || 'The promotion request could not be completed.',
      );
    }
    return response.data;
  }

  private async loadPromotion(tenantId: number, promotionId: number): Promise<void> {
    const seq = ++this.loadSequence;
    this.loading.set(true);
    this.promotionError.set('');
    this.clearPromotionPreviews();
    this.promotionFiles.set([]);
    this.existingPromotionMedia.set([]);

    try {
      const [detail, mediaResult] = await Promise.all([
        this.post<Record<string, unknown>>('/api/v1/promotions/mine/detail', 'getMyPromotion', {
          tenant_id: tenantId,
          promotion_id: promotionId,
        }),
        this.post<{ items?: Record<string, unknown>[] }>(
          '/api/v1/promotions/media/list',
          'listPromotionMedia',
          { tenant_id: tenantId, promotion_id: promotionId },
        ),
      ]);
      if (seq !== this.loadSequence) return;

      const promo =
        detail['promotion'] && typeof detail['promotion'] === 'object'
          ? (detail['promotion'] as Record<string, unknown>)
          : detail;
      const localValidUntil = this.utcDateTimeToLocalInput(promo['valid_until']);
      const fallbackMedia = Array.isArray(detail['media'])
        ? (detail['media'] as Record<string, unknown>[])
        : [];
      const media = Array.isArray(mediaResult.items) ? mediaResult.items : fallbackMedia;
      this.promotionTitle.set(String(promo['post_title'] ?? ''));
      this.promotionContent.set(String(promo['post_content'] ?? ''));
      this.promotionValidUntil.set(localValidUntil);
      this.originalPromotionValidUntil.set(localValidUntil);
      this.publicationStatus.set(
        String(promo['publication_status'] ?? 'DRAFT').toUpperCase() === 'PUBLISHED'
          ? 'PUBLISHED'
          : 'DRAFT',
      );
      this.existingPromotionMedia.set(media);
      this.stagedPromotionPrimaryIndex.set(media.length === 0 ? 0 : -1);
    } catch (error) {
      if (seq === this.loadSequence) {
        this.promotionError.set(this.auth.errorMessage(error));
      }
    } finally {
      if (seq === this.loadSequence) {
        this.loading.set(false);
      }
    }
  }

  close(): void {
    if (this.promotionMediaBusy()) return;
    this.clearPromotionPreviews();
    this.promotionFiles.set([]);
    this.promotionError.set('');
    this.closed.emit();
  }

  setPromotionField(field: 'title' | 'content' | 'validUntil', event: Event): void {
    const value = (event.target as HTMLInputElement | HTMLTextAreaElement).value;
    if (field === 'title') {
      this.promotionTitle.set(value);
      this.blacklist.scheduleCheck({
        post_title: value,
        post_content: this.promotionContent(),
      });
    } else if (field === 'content') {
      this.promotionContent.set(value);
      this.blacklist.scheduleCheck({
        post_title: this.promotionTitle(),
        post_content: value,
      });
    } else {
      this.promotionValidUntil.set(value);
    }
  }

  selectPromotionMedia(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.addPromotionMediaFiles(Array.from(input.files ?? []));
    input.value = '';
  }

  allowPromotionMediaDrop(event: DragEvent): void {
    event.preventDefault();
  }

  dropPromotionMedia(event: DragEvent): void {
    event.preventDefault();
    this.addPromotionMediaFiles(Array.from(event.dataTransfer?.files ?? []));
  }

  private addPromotionMediaFiles(files: File[]): void {
    const allowed = new Set([
      'image/jpeg',
      'image/png',
      'image/webp',
      'image/gif',
      'video/mp4',
      'video/webm',
      'audio/mpeg',
      'audio/wav',
      'audio/ogg',
      'application/pdf',
      'text/plain',
      'text/csv',
      'application/rtf',
    ]);
    const invalid = files.find(
      (file) => !allowed.has(file.type) || file.size < 1 || file.size > 100 * 1024 * 1024,
    );
    if (invalid) {
      this.promotionError.set(
        `"${invalid.name}" is not a supported file or exceeds the 100 MB limit.`,
      );
      return;
    }
    this.promotionError.set('');
    const nextPreviews = new Map(this.promotionMediaPreviews());
    for (const file of files) {
      if (
        file.type.startsWith('image/') ||
        file.type.startsWith('video/') ||
        file.type.startsWith('audio/')
      ) {
        nextPreviews.set(file, URL.createObjectURL(file));
      }
    }
    this.promotionMediaPreviews.set(nextPreviews);
    this.promotionFiles.update((current) => [...current, ...files]);
  }

  removePromotionMedia(index: number): void {
    const file = this.promotionFiles()[index];
    const previews = new Map(this.promotionMediaPreviews());
    if (file && previews.has(file)) {
      URL.revokeObjectURL(previews.get(file)!);
      previews.delete(file);
    }
    this.promotionMediaPreviews.set(previews);
    this.promotionFiles.update((files) => files.filter((_, position) => position !== index));
    if (this.stagedPromotionPrimaryIndex() === index) {
      this.stagedPromotionPrimaryIndex.set(
        this.existingPromotionMedia().some((m) => Number(m['is_primary']) === 1) ? -1 : 0,
      );
    } else if (this.stagedPromotionPrimaryIndex() > index) {
      this.stagedPromotionPrimaryIndex.update((i) => i - 1);
    }
  }

  setStagedPromotionPrimary(index: number): void {
    this.stagedPromotionPrimaryIndex.set(index);
  }

  async removeExistingPromotionMedia(media: Record<string, unknown>): Promise<void> {
    const tenantId = this.tenantId();
    const promotionId = this.promotionId();
    const mediaId = Number(media['id'] ?? 0);
    if (!tenantId || !promotionId || !mediaId || this.promotionMediaBusy()) return;

    this.promotionMediaBusy.set(true);
    this.promotionError.set('');
    const wasPublished = this.publicationStatus() === 'PUBLISHED';
    try {
      await this.withTemporaryUnpublish(tenantId, promotionId, wasPublished, async () => {
        await this.post('/api/v1/promotions/media/delete', 'deletePromotionMedia', {
          tenant_id: tenantId,
          promotion_id: promotionId,
          media_id: mediaId,
        });
      });
      this.existingPromotionMedia.update((items) =>
        items.filter((item) => Number(item['id']) !== mediaId),
      );
      this.notifications.success('Media attachment removed.');
    } catch (error) {
      this.promotionError.set(this.auth.errorMessage(error));
    } finally {
      this.promotionMediaBusy.set(false);
    }
  }

  async setExistingPromotionPrimary(media: Record<string, unknown>): Promise<void> {
    const tenantId = this.tenantId();
    const promotionId = this.promotionId();
    const mediaId = Number(media['id'] ?? 0);
    if (!tenantId || !promotionId || !mediaId || this.promotionMediaBusy()) return;

    this.promotionMediaBusy.set(true);
    this.promotionError.set('');
    const wasPublished = this.publicationStatus() === 'PUBLISHED';
    try {
      await this.withTemporaryUnpublish(tenantId, promotionId, wasPublished, async () => {
        await this.post('/api/v1/promotions/media/primary', 'setPrimaryPromotionMedia', {
          tenant_id: tenantId,
          promotion_id: promotionId,
          media_id: mediaId,
        });
      });
      this.existingPromotionMedia.update((items) =>
        items
          .map((item) => ({
            ...item,
            is_primary: Number(item['id']) === mediaId ? 1 : 0,
            display_order:
              Number(item['id']) === mediaId ? 0 : (Number(item['display_order']) || 1) + 1,
          }))
          .sort((a, b) => Number(a['display_order']) - Number(b['display_order'])),
      );
      this.stagedPromotionPrimaryIndex.set(-1);
      this.notifications.success('Primary media updated.');
    } catch (error) {
      this.promotionError.set(this.auth.errorMessage(error));
    } finally {
      this.promotionMediaBusy.set(false);
    }
  }

  async submitPromotion(): Promise<void> {
    const tenantId = this.tenantId();
    const promotionId = this.promotionId();
    if (!tenantId || !promotionId || !this.canUpdate() || this.promotionMediaBusy()) return;
    if (!this.promotionContent().trim()) {
      this.promotionError.set('Promotion content is required.');
      return;
    }
    const check = await this.blacklist.checkNow({
      post_title: this.promotionTitle().trim(),
      post_content: this.promotionContent().trim(),
    });
    if (!check.valid) {
      this.promotionError.set(check.message ?? 'Your content contains restricted words or phrases.');
      return;
    }

    const validUntilInput = this.promotionValidUntil().trim();
    const validUntilChanged = validUntilInput !== this.originalPromotionValidUntil();
    const validUntilUtc = validUntilInput ? this.localInputToUtcIso(validUntilInput) : null;

    if (validUntilInput && !validUntilUtc) {
      this.promotionError.set('Enter a valid expiry date and time.');
      return;
    }
    if (validUntilUtc && validUntilChanged && new Date(validUntilUtc).getTime() <= Date.now()) {
      this.promotionError.set('Valid until date and time must be in the future.');
      return;
    }

    this.promotionMediaBusy.set(true);
    this.promotionError.set('');
    const wasPublished = this.publicationStatus() === 'PUBLISHED';
    try {
      await this.withTemporaryUnpublish(tenantId, promotionId, wasPublished, async () => {
        const updatePayload: Record<string, unknown> = {
          tenant_id: tenantId,
          promotion_id: promotionId,
          post_title: this.promotionTitle().trim(),
          post_content: this.promotionContent().trim(),
        };
        if (validUntilChanged) {
          updatePayload['valid_until'] = validUntilUtc;
        }
        await this.post('/api/v1/promotions/update', 'updatePromotion', updatePayload);

        const files = this.promotionFiles();
        for (let index = 0; index < files.length; index++) {
          const file = files[index];
          const upload = await this.post<{
            upload_url: string;
            object_key: string;
            headers?: Record<string, string>;
          }>('/api/v1/promotions/media/upload-url', 'generatePromotionMediaUploadUrl', {
            tenant_id: tenantId,
            promotion_id: promotionId,
            original_file_name: file.name,
            mime_type: file.type,
            file_size_bytes: file.size,
          });
          this.promotionUploadProgress.set(0);
          await this.s3Upload.upload(
            upload.upload_url,
            file,
            upload.headers ?? { 'Content-Type': file.type },
            (progress) => this.promotionUploadProgress.set(progress),
          );
          const mediaType = file.type.startsWith('image/')
            ? 'IMAGE'
            : file.type.startsWith('video/')
              ? 'VIDEO'
              : file.type.startsWith('audio/')
                ? 'AUDIO'
                : 'DOCUMENT';
          const isPrimary =
            index === this.stagedPromotionPrimaryIndex() ||
            (this.existingPromotionMedia().length === 0 &&
              this.stagedPromotionPrimaryIndex() < 0 &&
              index === 0);
          await this.post('/api/v1/promotions/media/link', 'linkPromotionMedia', {
            tenant_id: tenantId,
            promotion_id: promotionId,
            file_path: upload.object_key,
            original_file_name: file.name,
            mime_type: file.type,
            file_size_bytes: file.size,
            media_type: mediaType,
            display_order: this.existingPromotionMedia().length + index,
            is_primary: isPrimary,
          });
        }
      });

      this.clearPromotionPreviews();
      this.promotionFiles.set([]);
      this.notifications.success('Promotion updated successfully.');
      this.saved.emit({ promotionId });
      this.closed.emit();
    } catch (error) {
      this.blacklist.applyServerError(error);
      const msg = this.auth.errorMessage(error);
      this.promotionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.promotionMediaBusy.set(false);
      this.promotionUploadProgress.set(0);
    }
  }

  private async withTemporaryUnpublish(
    tenantId: number,
    promotionId: number,
    wasPublished: boolean,
    operation: () => Promise<void>,
  ): Promise<void> {
    if (!wasPublished) {
      await operation();
      return;
    }
    await this.post('/api/v1/promotions/unpublish', 'unpublishPromotion', {
      tenant_id: tenantId,
      promotion_id: promotionId,
    });
    this.publicationStatus.set('DRAFT');
    try {
      await operation();
    } catch (error) {
      try {
        await this.post('/api/v1/promotions/publish', 'publishPromotion', {
          tenant_id: tenantId,
          promotion_id: promotionId,
        });
        this.publicationStatus.set('PUBLISHED');
      } catch {
        // Leave status as DRAFT if republish rollback fails.
      }
      throw error;
    }
    await this.post('/api/v1/promotions/publish', 'publishPromotion', {
      tenant_id: tenantId,
      promotion_id: promotionId,
    });
    this.publicationStatus.set('PUBLISHED');
  }

  private clearPromotionPreviews(): void {
    for (const url of this.promotionMediaPreviews().values()) {
      URL.revokeObjectURL(url);
    }
    this.promotionMediaPreviews.set(new Map());
  }

  private utcDateTimeToLocalInput(raw: unknown): string {
    const str = String(raw ?? '').trim();
    if (!str) return '';
    const normalized = str.includes('T') ? str : str.replace(' ', 'T');
    const isoUtc = normalized.endsWith('Z') ? normalized : `${normalized}Z`;
    const date = new Date(isoUtc);
    if (Number.isNaN(date.getTime())) return '';
    const pad = (n: number): string => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
  }

  private localInputToUtcIso(localValue: string): string | null {
    const trimmed = localValue.trim();
    if (!trimmed) return null;
    const parsed = new Date(trimmed);
    if (Number.isNaN(parsed.getTime())) return null;
    return parsed.toISOString();
  }
}
