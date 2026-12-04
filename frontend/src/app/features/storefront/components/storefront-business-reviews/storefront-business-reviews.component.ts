import { DatePipe, DecimalPipe } from '@angular/common';
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  input,
  signal,
  untracked,
} from '@angular/core';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { ProductReviewApiService } from '../../../../core/reviews/product-review-api.service';
import type {
  BusinessReviewItem,
  BusinessReviewsSummary,
} from '../../../../core/reviews/product-review.models';

@Component({
  selector: 'app-storefront-business-reviews',
  standalone: true,
  imports: [DatePipe, DecimalPipe, RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './storefront-business-reviews.component.html',
  styleUrl: './storefront-business-reviews.component.scss',
})
export class StorefrontBusinessReviewsComponent {
  private readonly reviewApi = inject(ProductReviewApiService);

  readonly businessSlug = input.required<string>();
  readonly businessName = input<string>('this business');

  readonly loading = signal(true);
  readonly loadingMore = signal(false);
  readonly error = signal('');
  readonly summary = signal<BusinessReviewsSummary | null>(null);
  readonly items = signal<BusinessReviewItem[]>([]);
  readonly page = signal(1);
  readonly totalCount = signal(0);
  readonly brokenImages = signal<Record<number, boolean>>({});

  readonly hasMore = computed(() => this.items().length < this.totalCount());
  readonly starKeys: ReadonlyArray<'5' | '4' | '3' | '2' | '1'> = ['5', '4', '3', '2', '1'];

  private lastLoadedSlug = '';

  constructor() {
    effect(() => {
      const slug = this.businessSlug();
      if (!slug || slug === this.lastLoadedSlug) return;
      untracked(() => {
        this.lastLoadedSlug = slug;
        void this.loadPage(slug, 1, false);
      });
    });
  }

  async loadMore(): Promise<void> {
    const slug = this.businessSlug();
    if (!slug || this.loadingMore() || !this.hasMore()) return;
    await this.loadPage(slug, this.page() + 1, true);
  }

  retry(): void {
    const slug = this.businessSlug();
    if (slug) {
      void this.loadPage(slug, 1, false);
    }
  }

  starFillPercent(star: '5' | '4' | '3' | '2' | '1'): number {
    const sum = this.summary();
    if (!sum || sum.total_reviews <= 0) return 0;
    return Math.round(((sum.rating_breakdown[star] ?? 0) / sum.total_reviews) * 100);
  }

  starCount(star: '5' | '4' | '3' | '2' | '1'): number {
    return this.summary()?.rating_breakdown[star] ?? 0;
  }

  productSlug(item: BusinessReviewItem): string {
    const base = item.product_name
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '');
    return `${base || 'product'}-${item.product_id}`;
  }

  markImageBroken(id: number): void {
    this.brokenImages.update((prev) => ({ ...prev, [id]: true }));
  }

  private async loadPage(slug: string, targetPage: number, append: boolean): Promise<void> {
    if (append) {
      this.loadingMore.set(true);
    } else {
      this.loading.set(true);
      this.error.set('');
    }
    try {
      const res = await firstValueFrom(this.reviewApi.getBusinessReviews(slug, targetPage, 6));
      if (res.status !== 'SUCCESS' || !res.data || Array.isArray(res.data)) {
        throw new Error(res.msgArr?.[0] || 'Unable to load customer reviews.');
      }
      const payload = res.data;
      this.summary.set(payload.summary);
      this.page.set(targetPage);
      this.totalCount.set(payload.pagination?.total_count ?? payload.items.length);
      if (append) {
        this.items.update((existing) => {
          const seen = new Set(existing.map((r) => r.id));
          return [...existing, ...payload.items.filter((r) => !seen.has(r.id))];
        });
      } else {
        this.items.set(payload.items);
      }
    } catch (err) {
      if (!append) {
        this.error.set(err instanceof Error ? err.message : 'Unable to load customer reviews.');
      }
    } finally {
      this.loading.set(false);
      this.loadingMore.set(false);
    }
  }
}
