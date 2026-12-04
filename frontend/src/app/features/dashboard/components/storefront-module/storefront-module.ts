import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  input,
  output,
  inject,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../../../core/auth/auth.service';
import { ConfirmationService, NotificationService } from '../../../../core/notifications';
import { WorkspaceContextService } from '../../../../core/workspace/workspace-context.service';
import { WorkspaceModuleApiService } from '../../../../core/workspace/workspace-module-api.service';
import { S3UploadService } from '../../../../core/storage/s3-upload.service';
import { WorkspaceDrawer } from '../../../../shared/workspace-drawer/workspace-drawer';
import { StatusBadgeComponent } from '../../../../shared/components/status-badge/status-badge.component';

interface StorefrontField {
  key: string;
  label: string;
  wide?: boolean;
  boolean?: boolean;
}
interface StorefrontFieldGroup {
  title: string;
  fields: StorefrontField[];
}

interface StorefrontForm {
  storefront_title: string;
  storefront_description: string;
  show_prices: boolean;
  accept_online_orders: boolean;
  whatsapp_enabled: boolean;
  whatsapp_number: string;
  theme_code: string;
}
const emptyForm = (): StorefrontForm => ({
  storefront_title: '',
  storefront_description: '',
  show_prices: false,
  accept_online_orders: false,
  whatsapp_enabled: false,
  whatsapp_number: '',
  theme_code: '',
});

@Component({
  selector: 'app-storefront-module',
  standalone: true,
  imports: [FormsModule, WorkspaceDrawer, StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './storefront-module.html',
  styleUrl: './storefront-module.scss',
})
export class StorefrontModule {
  readonly storefront = input.required<Record<string, unknown>>();
  readonly canEdit = input(false);
  readonly tenantId = input<number | null>(null);
  readonly drawerOnly = input(false);
  readonly refreshRequested = output<void>();
  readonly drawerClosed = output<void>();
  readonly form = signal<StorefrontForm>(emptyForm());
  readonly drawerOpen = signal(false);
  readonly saving = signal(false);
  readonly error = signal('');
  private readonly loadedStorefront = signal<Record<string, unknown> | null>(null);
  readonly brokenUrls = signal<Record<string, boolean>>({});
  readonly lightboxMedia = signal<{ url: string; caption: string } | null>(null);
  readonly logoFile = signal<File | null>(null);
  readonly coverFile = signal<File | null>(null);
  readonly logoPreviewUrl = signal<string | null>(null);
  readonly coverPreviewUrl = signal<string | null>(null);
  readonly removeLogo = signal(false);
  readonly removeCover = signal(false);
  readonly logoProgress = signal<number | null>(null);
  readonly coverProgress = signal<number | null>(null);
  private readonly auth = inject(AuthService);
  private readonly notifications = inject(NotificationService);
  private readonly confirmation = inject(ConfirmationService);
  private readonly s3Upload = inject(S3UploadService);
  private readonly destroyRef = inject(DestroyRef);
  private alive = true;

  constructor() {
    this.destroyRef.onDestroy(() => {
      this.alive = false;
      this.revokePreview('logo');
      this.revokePreview('cover');
    });
  }

  private readonly workspace = inject(WorkspaceContextService);
  private readonly api = inject(WorkspaceModuleApiService);

  readonly groups: StorefrontFieldGroup[] = [
    {
      title: 'Storefront identity',
      fields: [
        { key: 'storefront_title', label: 'Storefront title' },
        { key: 'storefront_description', label: 'Description', wide: true },
        { key: 'theme_code', label: 'Theme code' },
      ],
    },
    {
      title: 'Publication status',
      fields: [
        { key: 'storefront_status', label: 'Storefront status' },
        { key: 'publication_status', label: 'Publication status' },
        { key: 'approval_status', label: 'Business approval status' },
      ],
    },
    {
      title: 'Customer experience',
      fields: [
        { key: 'show_prices', label: 'Show product prices', boolean: true },
        { key: 'accept_online_orders', label: 'BCN Direct Trade Verified', boolean: true },
        { key: 'whatsapp_enabled', label: 'WhatsApp contact', boolean: true },
        { key: 'whatsapp_number', label: 'WhatsApp number' },
      ],
    },
  ];

  private resolvedTenantId(): number | null {
    return this.tenantId() ?? this.workspace.activeTenantId();
  }

  private effectiveStorefront(): Record<string, unknown> {
    return this.loadedStorefront() ?? this.storefront();
  }

  private applyStorefrontToForm(data: Record<string, unknown>): void {
    this.form.set({
      storefront_title: String(data['storefront_title'] ?? ''),
      storefront_description: String(data['storefront_description'] ?? ''),
      show_prices: data['show_prices'] === true || Number(data['show_prices']) === 1,
      accept_online_orders:
        data['accept_online_orders'] === true || Number(data['accept_online_orders']) === 1,
      whatsapp_enabled: data['whatsapp_enabled'] === true || Number(data['whatsapp_enabled']) === 1,
      whatsapp_number: String(data['whatsapp_number'] ?? ''),
      theme_code: String(data['theme_code'] ?? ''),
    });
  }

  async edit(): Promise<void> {
    const data = this.storefront();
    if (!this.canEdit()) return;
    this.resetMediaState();
    this.loadedStorefront.set(null);
    this.applyStorefrontToForm(data);
    this.error.set('');
    this.drawerOpen.set(true);

    const targetTenantId = this.resolvedTenantId();
    if (this.drawerOnly() && targetTenantId) {
      try {
        const fresh = await this.api.request<Record<string, unknown>>(
          '/api/v1/business/storefront/get',
          'getMyStorefront',
          { tenant_id: targetTenantId },
        );
        if (!this.alive || !this.drawerOpen()) return;
        if (fresh && typeof fresh === 'object') {
          const nestedBusiness =
            fresh['business'] && typeof fresh['business'] === 'object'
              ? (fresh['business'] as Record<string, unknown>)
              : {};
          const nestedStorefront =
            fresh['storefront'] && typeof fresh['storefront'] === 'object'
              ? (fresh['storefront'] as Record<string, unknown>)
              : fresh;
          const merged: Record<string, unknown> = {
            ...this.storefront(),
            ...nestedBusiness,
            ...nestedStorefront,
          };
          this.loadedStorefront.set(merged);
          this.applyStorefrontToForm(merged);
        }
      } catch (error) {
        if (this.alive && this.drawerOpen()) {
          this.error.set(this.auth.errorMessage(error));
        }
      }
    }
  }

  closeDrawer(): void {
    this.drawerOpen.set(false);
    this.loadedStorefront.set(null);
    this.resetMediaState();
    this.drawerClosed.emit();
  }

  onMediaSelected(kind: 'logo' | 'cover', event: Event): void {
    const input = event.target as HTMLInputElement | null;
    const file = input?.files?.[0] ?? null;
    if (input) input.value = '';
    if (!file) return;

    const allowed = new Set(['image/jpeg', 'image/png', 'image/webp']);
    if (!allowed.has(file.type)) {
      this.error.set('Please select a JPG, PNG, or WEBP image.');
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      this.error.set('Image size must be 5 MB or less.');
      return;
    }

    this.error.set('');
    this.revokePreview(kind);
    const previewUrl = URL.createObjectURL(file);
    if (kind === 'logo') {
      this.logoFile.set(file);
      this.logoPreviewUrl.set(previewUrl);
      this.removeLogo.set(false);
    } else {
      this.coverFile.set(file);
      this.coverPreviewUrl.set(previewUrl);
      this.removeCover.set(false);
    }
  }

  clearSelectedMedia(kind: 'logo' | 'cover'): void {
    this.revokePreview(kind);
    if (kind === 'logo') {
      this.logoFile.set(null);
      this.logoProgress.set(null);
    } else {
      this.coverFile.set(null);
      this.coverProgress.set(null);
    }
  }

  markMediaForRemoval(kind: 'logo' | 'cover'): void {
    this.clearSelectedMedia(kind);
    if (kind === 'logo') {
      this.removeLogo.set(true);
    } else {
      this.removeCover.set(true);
    }
  }

  activeDrawerLogoUrl(): string {
    if (this.logoPreviewUrl()) return this.logoPreviewUrl() ?? '';
    return this.removeLogo() ? '' : this.logoUrl();
  }

  activeDrawerCoverUrl(): string {
    if (this.coverPreviewUrl()) return this.coverPreviewUrl() ?? '';
    return this.removeCover() ? '' : this.coverUrl();
  }

  updateText(
    field: 'storefront_title' | 'storefront_description' | 'whatsapp_number' | 'theme_code',
    value: string,
  ): void {
    this.form.update((form) => ({ ...form, [field]: value }));
  }

  updateToggle(
    field: 'show_prices' | 'accept_online_orders' | 'whatsapp_enabled',
    value: boolean,
  ): void {
    this.form.update((form) => ({ ...form, [field]: value }));
  }

  async save(): Promise<void> {
    const tenantId = this.resolvedTenantId(),
      form = this.form();
    if (!tenantId || !form.storefront_title.trim()) {
      this.error.set('A storefront title and active business workspace are required.');
      return;
    }
    if (form.whatsapp_enabled && !/^\+?[0-9]{8,15}$/.test(form.whatsapp_number.trim())) {
      this.error.set(
        'Enter a valid WhatsApp number with 8 to 15 digits and an optional leading plus sign.',
      );
      return;
    }
    if (this.saving()) return;
    this.saving.set(true);
    this.error.set('');
    try {
      const payload: Record<string, unknown> = {
        tenant_id: tenantId,
        storefront_title: form.storefront_title.trim(),
        storefront_description: form.storefront_description.trim(),
        show_prices: form.show_prices,
        accept_online_orders: form.accept_online_orders,
        whatsapp_enabled: form.whatsapp_enabled,
        whatsapp_number: form.whatsapp_enabled ? form.whatsapp_number.trim() : '',
        theme_code: form.theme_code.trim(),
      };

      const uploadedLogoKey = await this.uploadMediaIfSelected('logo', tenantId);
      if (uploadedLogoKey !== undefined) {
        payload['logo_path'] = uploadedLogoKey;
      } else if (this.removeLogo()) {
        payload['logo_path'] = '';
      }

      const uploadedCoverKey = await this.uploadMediaIfSelected('cover', tenantId);
      if (uploadedCoverKey !== undefined) {
        payload['cover_image_path'] = uploadedCoverKey;
      } else if (this.removeCover()) {
        payload['cover_image_path'] = '';
      }

      await this.api.request('/api/v1/business/storefront/update', 'updateMyStorefront', payload);
      if (!this.alive) return;
      this.closeDrawer();
      this.notifications.success('Storefront settings saved successfully.');
      this.refreshRequested.emit();
    } catch (error) {
      if (this.alive) {
        const msg = this.auth.errorMessage(error);
        this.error.set(msg);
        this.notifications.error(msg);
      }
    } finally {
      if (this.alive) {
        this.saving.set(false);
        this.logoProgress.set(null);
        this.coverProgress.set(null);
      }
    }
  }

  private async uploadMediaIfSelected(
    kind: 'logo' | 'cover',
    tenantId: number,
  ): Promise<string | undefined> {
    const file = kind === 'logo' ? this.logoFile() : this.coverFile();
    if (!file) return undefined;
    const progressSignal = kind === 'logo' ? this.logoProgress : this.coverProgress;
    progressSignal.set(0);
    const upload = await this.api.request<{
      upload_url: string;
      object_key: string;
      required_headers: Record<string, string>;
    }>('/api/v1/business/media/upload-url', 'generateBusinessMediaUploadUrl', {
      tenant_id: tenantId,
      media_type: kind,
      mime_type: file.type,
      file_size: file.size,
    });
    await this.s3Upload.upload(upload.upload_url, file, upload.required_headers, (pct) => {
      if (this.alive) progressSignal.set(pct);
    });
    return upload.object_key;
  }

  private resetMediaState(): void {
    this.clearSelectedMedia('logo');
    this.clearSelectedMedia('cover');
    this.removeLogo.set(false);
    this.removeCover.set(false);
  }

  private revokePreview(kind: 'logo' | 'cover'): void {
    const previewSignal = kind === 'logo' ? this.logoPreviewUrl : this.coverPreviewUrl;
    const current = previewSignal();
    if (current) {
      URL.revokeObjectURL(current);
      previewSignal.set(null);
    }
  }

  async togglePublication(): Promise<void> {
    if (!this.canEdit() || this.saving()) return;
    const publish = this.status() !== 'PUBLISHED';
    const confirmed = await this.confirmation.confirm({
      type: publish ? 'standard' : 'warning',
      title: publish ? 'Publish Storefront' : 'Unpublish Storefront',
      message: publish ? 'Publish this storefront now?' : 'Unpublish this storefront?',
      consequences: publish
        ? 'Your storefront will become visible to customers on the BBG marketplace.'
        : 'Your storefront will be hidden from public marketplace visitors until republished.',
      confirmText: publish ? 'Publish' : 'Unpublish',
    });
    if (!confirmed.confirmed) return;
    const tenantId = this.resolvedTenantId();
    if (!tenantId) return;
    this.saving.set(true);
    this.error.set('');
    try {
      await this.api.request(
        publish ? '/api/v1/business/storefront/publish' : '/api/v1/business/storefront/unpublish',
        publish ? 'publishMyStorefront' : 'unpublishMyStorefront',
        { tenant_id: tenantId },
      );
      if (!this.alive) return;
      this.notifications.success(publish ? 'Storefront published successfully.' : 'Storefront unpublished.');
      this.refreshRequested.emit();
    } catch (error) {
      if (this.alive) {
        const msg = this.auth.errorMessage(error);
        this.error.set(msg);
        this.notifications.error(msg);
      }
    } finally {
      if (this.alive) this.saving.set(false);
    }
  }

  display(value: unknown, boolean = false): string {
    return boolean
      ? value === true || Number(value) === 1
        ? 'Enabled'
        : 'Disabled'
      : value === null || value === undefined || value === ''
        ? 'Not provided'
        : String(value);
  }

  status(): string {
    return String(this.effectiveStorefront()['publication_status'] ?? 'Not published');
  }

  logoUrl(): string {
    const val = this.effectiveStorefront()['logo_url'];
    return typeof val === 'string' && val.trim() && !this.brokenUrls()[val.trim()] ? val.trim() : '';
  }

  coverUrl(): string {
    const val = this.effectiveStorefront()['cover_image_url'];
    return typeof val === 'string' && val.trim() && !this.brokenUrls()[val.trim()] ? val.trim() : '';
  }

  markBroken(url: string): void {
    if (!url) return;
    this.brokenUrls.update((prev) => ({ ...prev, [url]: true }));
  }

  initials(): string {
    const source = this.effectiveStorefront();
    const name = String(source['storefront_title'] ?? source['business_name'] ?? 'S').trim();
    return (
      name
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => p.charAt(0).toUpperCase())
        .join('') || 'S'
    );
  }

  openLightbox(url: string, caption: string): void {
    if (!url) return;
    this.lightboxMedia.set({ url, caption });
  }

  closeLightbox(): void {
    this.lightboxMedia.set(null);
  }
}
