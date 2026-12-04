import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  ElementRef,
  HostListener,
  OnInit,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import {
  ActivatedRoute,
  NavigationEnd,
  Router,
  RouterLink,
  RouterLinkActive,
  RouterOutlet,
} from '@angular/router';
import { filter } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { AuthService } from '../../core/auth/auth.service';
import { PwaInstallService } from '../../core/pwa/pwa-install.service';
import { ThemeService } from '../../core/theme/theme.service';
import { WhatsAppService } from '../../core/whatsapp/whatsapp.service';
import type { MarketplaceBusinessDetail } from '../../core/marketplace/marketplace-api.service';
import { StorefrontContextService } from './storefront-context.service';
import { UserProfileDrawerComponent } from '../../shared/user-profile-drawer/user-profile-drawer';
import { NotificationBellComponent } from '../../shared/components/notification-bell/notification-bell.component';
import {
  PublicBottomNavComponent,
  PublicBottomNavItem,
} from '../../shared/components/public-bottom-nav/public-bottom-nav.component';

@Component({
  changeDetection: ChangeDetectionStrategy.OnPush,
  selector: 'app-storefront-layout',
  imports: [
    RouterLink,
    RouterLinkActive,
    RouterOutlet,
    UserProfileDrawerComponent,
    NotificationBellComponent,
    PublicBottomNavComponent,
  ],
  providers: [StorefrontContextService],
  templateUrl: './storefront-layout.html',
  styleUrl: './storefront-layout.scss',
})
export class StorefrontLayout implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly destroyRef = inject(DestroyRef);
  private readonly router = inject(Router);
  private readonly hostEl = inject(ElementRef<HTMLElement>);

  readonly context = inject(StorefrontContextService);
  readonly auth = inject(AuthService);
  readonly pwa = inject(PwaInstallService);
  readonly theme = inject(ThemeService);
  private readonly whatsApp = inject(WhatsAppService);
  slug = '';
  currentUrl = '';
  readonly menuOpen = signal(false);
  readonly year = new Date().getFullYear();
  private readonly profileDrawer = viewChild(UserProfileDrawerComponent);

  isWhatsAppAvailable(data: MarketplaceBusinessDetail): boolean {
    return Boolean(data.storefront.whatsapp_enabled && data.business.whatsapp_available);
  }

  openWhatsApp(data: MarketplaceBusinessDetail): void {
    this.whatsApp.initiateBusinessWhatsApp(data.business.business_slug, 'storefront_footer');
  }

  get brandName(): string {
    const detail = this.context.detail();
    return detail?.storefront.title || detail?.business.business_name || 'Business storefront';
  }

  get navItems(): PublicBottomNavItem[] {
    const base = ['/store', this.slug];
    const items: PublicBottomNavItem[] = [
      { label: 'Home', commands: [...base], icon: 'home', exact: true },
    ];
    if (this.context.detail()?.storefront.catalogue_enabled) {
      items.push({ label: 'Products', commands: [...base, 'products'], icon: 'products' });
    }
    if (this.context.detail()?.storefront.promotions_enabled) {
      items.push({ label: 'Promotions', commands: [...base, 'promotions'], icon: 'promotions' });
    }
    items.push(
      { label: 'About', commands: [...base, 'about'], icon: 'about' },
      { label: 'Marketplace', commands: ['/'], icon: 'marketplace', exact: true },
    );
    return items;
  }

  get mobileBottomNavItems(): PublicBottomNavItem[] {
    const base = ['/store', this.slug];
    const items: PublicBottomNavItem[] = [
      { label: 'Home', commands: [...base], icon: 'home', exact: true },
    ];
    if (this.context.detail()?.storefront.catalogue_enabled) {
      items.push({ label: 'Products', commands: [...base, 'products'], icon: 'products' });
    }
    if (this.context.detail()?.storefront.promotions_enabled) {
      items.push({ label: 'Promotions', commands: [...base, 'promotions'], icon: 'promotions' });
    }
    items.push({ label: 'About', commands: [...base, 'about'], icon: 'about' });

    if (this.auth.isAuthenticated()) {
      items.push({
        label: 'Profile',
        icon: 'profile',
        action: () => this.openProfileDrawer(),
        active: this.profileDrawer()?.open() ?? false,
      });
    } else {
      items.push({
        label: 'Profile',
        commands: [...base, 'login'],
        queryParams: { returnUrl: this.currentUrl },
        icon: 'profile',
      });
    }
    return items;
  }

  openProfileDrawer(): void {
    this.closeMenu();
    this.profileDrawer()?.show();
  }

  @HostListener('document:keydown.escape')
  onEscape(): void {
    if (this.menuOpen()) this.closeMenu();
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: Event): void {
    if (!this.menuOpen()) return;
    const header = this.hostEl.nativeElement.querySelector('.store-header');
    if (header && !header.contains(event.target as Node)) {
      this.closeMenu();
    }
  }

  @HostListener('window:resize')
  onResize(): void {
    if (this.menuOpen() && window.innerWidth > 1000) {
      this.closeMenu();
    }
  }

  toggleMenu(): void {
    this.menuOpen.update((open) => !open);
  }
  closeMenu(): void {
    this.menuOpen.set(false);
  }
  toggleTheme(): void {
    this.theme.toggle();
  }
  installApp(event?: Event): void {
    const anchor = event?.currentTarget instanceof HTMLElement ? event.currentTarget : null;
    void this.pwa.triggerInstall(anchor);
    this.closeMenu();
  }

  ngOnInit(): void {
    this.router.events
      .pipe(
        filter((event): event is NavigationEnd => event instanceof NavigationEnd),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe((event) => {
        this.currentUrl = event.urlAfterRedirects;
        this.closeMenu();
      });

    this.route.paramMap.pipe(takeUntilDestroyed(this.destroyRef)).subscribe((params) => {
      const slug = params.get('businessSlug') || '';
      this.slug = slug;
      this.currentUrl = this.router.url;
      this.closeMenu();

      void this.context.load(slug);
    });
  }
}
