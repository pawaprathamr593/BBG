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
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../../core/auth/auth.service';
import { BlacklistApiService } from '../../../core/blacklist/blacklist-api.service';
import { BlacklistFormChecker } from '../../../core/blacklist/blacklist-field-checker';
import { ConfirmationService, NotificationService } from '../../../core/notifications';
import { BlacklistHighlightFieldComponent } from '../../../shared/components/blacklist-highlight-field/blacklist-highlight-field.component';
import { BlacklistSummaryComponent } from '../../../shared/components/blacklist-summary/blacklist-summary.component';
import { WorkspaceDrawer } from '../../../shared/workspace-drawer/workspace-drawer';
import {
  CatalogueApiService,
  CatalogueCategory,
  CatalogueProduct,
  CatalogueUnit,
  ProductMedia,
} from '../catalogue-api.service';

export interface ProductEditorForm {
  product_code: string;
  product_name: string;
  description: string;
  category_id: number | null;
  base_unit_id: number | null;
  brand_name: string;
  barcode: string;
  cost_price: number;
  selling_price: number;
  tax_rate: number;
  publication_status: 'DRAFT' | 'PUBLISHED';
}

const emptyProductForm = (): ProductEditorForm => ({
  product_code: '',
  product_name: '',
  description: '',
  category_id: null,
  base_unit_id: null,
  brand_name: '',
  barcode: '',
  cost_price: 0,
  selling_price: 0,
  tax_rate: 0,
  publication_status: 'DRAFT',
});

@Component({
  selector: 'app-product-editor-drawer',
  standalone: true,
  imports: [FormsModule, WorkspaceDrawer, BlacklistHighlightFieldComponent, BlacklistSummaryComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './product-editor-drawer.component.html',
  styleUrl: './product-editor-drawer.component.scss',
})
export class ProductEditorDrawerComponent {
  private readonly api = inject(CatalogueApiService);
  private readonly auth = inject(AuthService);
  private readonly confirmation = inject(ConfirmationService);
  private readonly notifications = inject(NotificationService);
  private readonly blacklistApi = inject(BlacklistApiService);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly blacklist = new BlacklistFormChecker(this.blacklistApi, {
    product_name: 'Product name',
    description: 'Description',
  });

  readonly open = input(false);
  readonly tenantId = input<number | null>(null);
  readonly product = input<CatalogueProduct | null>(null);
  readonly productId = input<number | null>(null);
  readonly unitsInput = input<CatalogueUnit[]>([]);
  readonly categoriesInput = input<CatalogueCategory[]>([]);
  readonly canCreate = input(false);
  readonly canUpdate = input(false);

  readonly closed = output<void>();
  readonly saved = output<{ productId: number; created: boolean }>();

  readonly editingId = signal<number | null>(null);
  readonly loadingProduct = signal(false);
  readonly saving = signal(false);
  readonly formError = signal('');

  readonly units = signal<CatalogueUnit[]>([]);
  readonly categories = signal<CatalogueCategory[]>([]);

  readonly selectedMediaFiles = signal<File[]>([]);
  readonly existingMedia = signal<ProductMedia[]>([]);
  readonly stagedPrimaryIndex = signal<number>(-1);
  readonly mediaBusy = signal(false);
  readonly mediaUploadProgress = signal(0);
  readonly mediaError = signal('');
  readonly brokenMediaUrls = signal<Record<string, boolean>>({});
  readonly lightboxMedia = signal<{ url: string; caption: string } | null>(null);

  form: ProductEditorForm = emptyProductForm();
  private readonly mediaPreviewUrls = new Map<File, string>();
  private loadSequence = 0;

  constructor() {
    this.destroyRef.onDestroy(() => this.clearSelectedMedia());

    effect(() => {
      const preloadedUnits = this.unitsInput();
      if (preloadedUnits.length > 0) {
        untracked(() => this.units.set(preloadedUnits));
      }
    });

    effect(() => {
      const preloadedCategories = this.categoriesInput();
      if (preloadedCategories.length > 0) {
        untracked(() => this.categories.set(preloadedCategories));
      }
    });

    effect(() => {
      const isOpen = this.open();
      const tenantId = this.tenantId();
      const product = this.product();
      const productId = this.productId();

      untracked(() => {
        if (!isOpen) {
          this.loadSequence += 1;
          return;
        }
        void this.initializeDrawer(tenantId, product, productId);
      });
    });
  }

  private async initializeDrawer(
    tenantId: number | null,
    product: CatalogueProduct | null,
    productId: number | null,
  ): Promise<void> {
    const seq = ++this.loadSequence;
    this.formError.set('');
    this.mediaError.set('');
    this.clearSelectedMedia();
    this.existingMedia.set([]);
    this.brokenMediaUrls.set({});

    const targetId = product?.id ?? productId;
    if (!targetId) {
      this.editingId.set(null);
      this.form = emptyProductForm();
      this.stagedPrimaryIndex.set(0);
      this.loadingProduct.set(false);
      return;
    }

    this.editingId.set(targetId);
    this.stagedPrimaryIndex.set(-1);

    if (product) {
      this.applyProductToForm(product);
      if (tenantId) {
        try {
          const items = await this.api.listProductMedia(tenantId, product.id);
          if (seq !== this.loadSequence) return;
          this.existingMedia.set(items);
          this.stagedPrimaryIndex.set(items.some((m) => m.is_primary === 1) ? -1 : 0);
        } catch (error) {
          if (seq === this.loadSequence) {
            this.mediaError.set(this.auth.errorMessage(error));
          }
        }
      }
      return;
    }

    if (!tenantId) {
      this.formError.set('Business context is required to edit this product.');
      return;
    }

    this.loadingProduct.set(true);
    try {
      const [detail, mediaItems, unitList, categoryList] = await Promise.all([
        this.api.getProduct(tenantId, targetId),
        this.api.listProductMedia(tenantId, targetId),
        this.units().length > 0 ? Promise.resolve(this.units()) : this.api.listUnits(),
        this.categories().length > 0
          ? Promise.resolve(this.categories())
          : this.api.listCategories(tenantId),
      ]);
      if (seq !== this.loadSequence) return;
      this.units.set(unitList);
      this.categories.set(categoryList);
      this.applyProductToForm(detail);
      this.existingMedia.set(mediaItems);
      this.stagedPrimaryIndex.set(mediaItems.some((m) => m.is_primary === 1) ? -1 : 0);
    } catch (error) {
      if (seq === this.loadSequence) {
        this.formError.set(this.auth.errorMessage(error));
      }
    } finally {
      if (seq === this.loadSequence) {
        this.loadingProduct.set(false);
      }
    }
  }

  private applyProductToForm(product: CatalogueProduct): void {
    this.form = {
      product_code: product.product_code,
      product_name: product.product_name,
      description: product.description ?? '',
      category_id: product.category_id,
      base_unit_id: product.base_unit_id,
      brand_name: product.brand_name ?? '',
      barcode: product.barcode ?? '',
      cost_price: Number(product.cost_price) || 0,
      selling_price: Number(product.selling_price) || 0,
      tax_rate: Number(product.tax_rate) || 0,
      publication_status: product.publication_status,
    };
  }

  closeForm(): void {
    if (this.saving()) return;
    this.formError.set('');
    this.clearSelectedMedia();
    this.existingMedia.set([]);
    this.mediaError.set('');
    this.closed.emit();
  }

  private clearSelectedMedia(): void {
    for (const url of this.mediaPreviewUrls.values()) URL.revokeObjectURL(url);
    this.mediaPreviewUrls.clear();
    this.selectedMediaFiles.set([]);
  }

  previewMediaUrl(file: File): string | null {
    return this.mediaPreviewUrls.get(file) ?? null;
  }

  selectMedia(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.addMediaFiles(Array.from(input.files ?? []));
    input.value = '';
  }

  allowMediaDrop(event: DragEvent): void {
    event.preventDefault();
  }

  dropMedia(event: DragEvent): void {
    event.preventDefault();
    this.addMediaFiles(Array.from(event.dataTransfer?.files ?? []));
  }

  private addMediaFiles(files: File[]): void {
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
      this.mediaError.set(`"${invalid.name}" is not a supported file or exceeds the 100 MB limit.`);
      return;
    }
    this.mediaError.set('');
    for (const file of files) {
      if (
        file.type.startsWith('image/') ||
        file.type.startsWith('video/') ||
        file.type.startsWith('audio/')
      ) {
        this.mediaPreviewUrls.set(file, URL.createObjectURL(file));
      }
    }
    this.selectedMediaFiles.update((current) => [...current, ...files]);
  }

  removeSelectedMedia(index: number): void {
    const file = this.selectedMediaFiles()[index];
    const previewUrl = file ? this.mediaPreviewUrls.get(file) : undefined;
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    if (file) this.mediaPreviewUrls.delete(file);
    this.selectedMediaFiles.update((files) => files.filter((_, position) => position !== index));
    if (this.stagedPrimaryIndex() === index) {
      this.stagedPrimaryIndex.set(this.existingMedia().some((m) => m.is_primary === 1) ? -1 : 0);
    } else if (this.stagedPrimaryIndex() > index) {
      this.stagedPrimaryIndex.update((i) => i - 1);
    }
  }

  isStagedPrimary(index: number): boolean {
    if (this.stagedPrimaryIndex() === index) return true;
    return (
      this.stagedPrimaryIndex() < 0 &&
      !this.existingMedia().some((media) => media.is_primary === 1) &&
      index === 0
    );
  }

  setStagedPrimary(index: number): void {
    this.stagedPrimaryIndex.set(index);
  }

  async setExistingPrimary(media: ProductMedia): Promise<void> {
    const tenantId = this.tenantId();
    const productId = this.editingId();
    if (!tenantId || !productId || !this.canUpdate() || this.mediaBusy()) return;
    this.mediaBusy.set(true);
    this.mediaError.set('');
    try {
      await this.api.setPrimaryProductMedia(tenantId, productId, media.id);
      this.existingMedia.update((items) =>
        items.map((item) => ({
          ...item,
          is_primary: item.id === media.id ? 1 : 0,
        })),
      );
      this.stagedPrimaryIndex.set(-1);
    } catch (error) {
      this.mediaError.set(this.auth.errorMessage(error));
    } finally {
      this.mediaBusy.set(false);
    }
  }

  async removeExistingMedia(media: ProductMedia): Promise<void> {
    const tenantId = this.tenantId();
    const productId = this.editingId();
    if (!tenantId || !productId || !this.canUpdate() || this.mediaBusy()) return;
    const confirmed = await this.confirmation.confirm({
      type: 'destructive',
      title: 'Remove Media',
      message: `Remove "${media.original_file_name}" from this product?`,
      confirmText: 'Remove',
    });
    if (!confirmed.confirmed) return;
    this.mediaBusy.set(true);
    this.mediaError.set('');
    try {
      await this.api.deleteProductMedia(tenantId, productId, media.id);
      this.existingMedia.update((items) => items.filter((item) => item.id !== media.id));
      if (media.is_primary === 1 && !this.existingMedia().some((m) => m.is_primary === 1)) {
        this.stagedPrimaryIndex.set(0);
      }
      this.notifications.success('Media attachment removed.');
    } catch (error) {
      this.blacklist.applyServerError(error);
      const msg = this.auth.errorMessage(error);
      this.mediaError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.mediaBusy.set(false);
    }
  }

  markMediaBroken(url: string | null | undefined): void {
    if (!url) return;
    this.brokenMediaUrls.update((current) => ({ ...current, [url]: true }));
  }

  isMediaBroken(url: string | null | undefined): boolean {
    return !url || Boolean(this.brokenMediaUrls()[url]);
  }

  openLightbox(url: string | null | undefined, caption = 'Product image'): void {
    if (!url || this.isMediaBroken(url)) return;
    this.lightboxMedia.set({ url, caption });
  }

  closeLightbox(): void {
    this.lightboxMedia.set(null);
  }

  mediaKind(mime: string): string {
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

  formatFileSize(bytes: number): string {
    return bytes < 1024 * 1024
      ? `${Math.max(1, Math.round(bytes / 1024))} KB`
      : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  }

  protected onBlacklistInput(): void {
    this.blacklist.scheduleCheck({
      product_name: this.form.product_name,
      description: this.form.description,
    });
  }

  async saveProduct(): Promise<void> {
    const tenantId = this.tenantId();
    const editingId = this.editingId();
    const canSave = editingId !== null ? this.canUpdate() : this.canCreate();
    if (!tenantId || !canSave || !this.form.base_unit_id) {
      this.formError.set('Select a valid base unit before saving.');
      return;
    }
    if (
      [this.form.cost_price, this.form.selling_price, this.form.tax_rate].some(
        (value) => !Number.isFinite(Number(value)) || Number(value) < 0,
      ) ||
      this.form.tax_rate > 100
    ) {
      this.formError.set('Prices must be non-negative and tax rate must be between 0 and 100.');
      return;
    }
    const check = await this.blacklist.checkNow({
      product_name: this.form.product_name,
      description: this.form.description,
    });
    if (!check.valid) {
      this.formError.set(check.message ?? 'Your content contains restricted words or phrases.');
      return;
    }
    const payload = {
      product_code: this.form.product_code.trim(),
      product_name: this.form.product_name.trim(),
      description: this.form.description.trim(),
      category_id: this.form.category_id,
      base_unit_id: this.form.base_unit_id,
      brand_name: this.form.brand_name.trim(),
      barcode: this.form.barcode.trim(),
      cost_price: this.form.cost_price,
      selling_price: this.form.selling_price,
      tax_rate: this.form.tax_rate,
      publication_status: this.form.publication_status,
    };
    this.saving.set(true);
    this.formError.set('');
    try {
      const saved = editingId
        ? await this.api.updateProduct(tenantId, editingId, payload)
        : await this.api.createProduct(tenantId, payload);
      const productId = editingId ?? Number(saved.id);
      if (!productId) {
        throw new Error(
          'Product was saved but its identifier was not returned. Media upload could not continue.',
        );
      }
      this.editingId.set(productId);
      const files = this.selectedMediaFiles();
      if (files.length) {
        this.mediaBusy.set(true);
        for (let i = 0; i < files.length; i++) {
          const file = files[i];
          this.mediaUploadProgress.set(0);
          const displayOrder = this.existingMedia().length + i;
          const makePrimary = this.isStagedPrimary(i);
          await this.api.uploadAndLinkProductMedia(
            tenantId,
            productId,
            file,
            displayOrder,
            makePrimary,
            (progress) => this.mediaUploadProgress.set(progress),
          );
        }
        this.selectedMediaFiles.set([]);
        this.existingMedia.set(await this.api.listProductMedia(tenantId, productId));
        this.mediaBusy.set(false);
      }
      this.clearSelectedMedia();
      const msg = editingId ? 'Product updated successfully.' : 'Product created successfully.';
      this.notifications.success(msg);
      this.saved.emit({ productId, created: !editingId });
      this.closed.emit();
    } catch (error) {
      this.blacklist.applyServerError(error);
      const msg = this.auth.errorMessage(error);
      this.formError.set(msg);
      this.mediaError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.mediaBusy.set(false);
      this.mediaUploadProgress.set(0);
      this.saving.set(false);
    }
  }
}
