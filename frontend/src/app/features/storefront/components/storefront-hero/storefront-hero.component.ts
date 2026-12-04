import { ChangeDetectionStrategy, Component, computed, input, output, signal } from '@angular/core';
import { RouterLink } from '@angular/router';

export interface StorefrontHeroBreadcrumb {
  label: string;
  commands?: Array<string | number>;
}

@Component({
  selector: 'app-storefront-hero',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink],
  templateUrl: './storefront-hero.component.html',
  styleUrl: './storefront-hero.component.scss',
})
export class StorefrontHeroComponent {
  readonly eyebrow = input<string>('');
  readonly categoryLabel = input<string>('');
  readonly title = input.required<string>();
  readonly accentSuffix = input<string>('.');
  readonly description = input<string>('');
  readonly coverImageUrl = input<string | null>(null);
  readonly coverAlt = input<string>('Storefront cover image');
  readonly breadcrumbs = input<StorefrontHeroBreadcrumb[]>([]);
  readonly compact = input<boolean>(false);
  readonly canEdit = input<boolean>(false);

  readonly editRequested = output<void>();

  private readonly brokenUrls = signal<Record<string, boolean>>({});

  readonly activeCoverUrl = computed(() => {
    const url = this.coverImageUrl()?.trim() ?? '';
    return url && !this.brokenUrls()[url] ? url : null;
  });

  markBroken(url: string | null): void {
    const trimmed = url?.trim();
    if (!trimmed) return;
    this.brokenUrls.update((prev) => ({ ...prev, [trimmed]: true }));
  }
}
