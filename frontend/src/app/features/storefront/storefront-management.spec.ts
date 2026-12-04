import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { vi } from 'vitest';
import { AuthDialogService } from '../../core/auth/auth-dialog.service';
import { AuthService } from '../../core/auth/auth.service';
import { DashboardApiService } from '../../core/dashboard/dashboard-api.service';
import { EngagementApiService } from '../../core/engagement/engagement-api.service';
import { MarketplaceApiService } from '../../core/marketplace/marketplace-api.service';
import { WhatsAppService } from '../../core/whatsapp/whatsapp.service';
import { ProductCardComponent } from '../../shared/components/product-card/product-card';
import { PromotionCard } from '../../shared/components/promotion-card/promotion-card';
import type { ProductCardModel, PromotionCardModel } from '../../shared/models/marketplace-card.models';
import { StorefrontHeroComponent } from './components/storefront-hero/storefront-hero.component';
import { StorefrontContextService } from './storefront-context.service';

describe('Storefront direct management controls & permissions', () => {
  const sampleProduct: ProductCardModel = {
    id: 42,
    product_name: 'Artisan Filter Coffee',
    description: 'Freshly roasted single-origin beans.',
    category_name: 'Beverages',
    brand_name: 'BBG Roasters',
    selling_price: 450,
    media: [],
    unit: { symbol: 'pkt' },
    business: { business_name: 'BBG Roasters', business_slug: 'bbg-roasters' },
    created_on: '2026-10-01T00:00:00Z',
  };

  const samplePromotion: PromotionCardModel = {
    id: 77,
    post_title: 'Festive Combo Offer',
    post_content: 'Save 20% on all coffee packs.',
    published_on: '2026-10-01T00:00:00Z',
    valid_until: '2026-12-31T23:59:59Z',
    business_name: 'BBG Roasters',
    business_slug: 'bbg-roasters',
    logo_path: null,
    media: [],
  };

  it('shows ProductCard floating edit button only when canEdit is true and prevents card navigation', () => {
    TestBed.configureTestingModule({
      imports: [ProductCardComponent],
      providers: [
        {
          provide: WhatsAppService,
          useValue: { isWhatsAppAvailable: () => false, initiateProductWhatsApp: vi.fn() },
        },
      ],
    });

    const fixture = TestBed.createComponent(ProductCardComponent);
    fixture.componentRef.setInput('product', sampleProduct);
    fixture.componentRef.setInput('canEdit', false);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('.btn-card-edit-float')).toBeNull();

    fixture.componentRef.setInput('canEdit', true);
    fixture.detectChanges();

    const btn: HTMLButtonElement | null = fixture.nativeElement.querySelector('.btn-card-edit-float');
    expect(btn).not.toBeNull();
    expect(btn?.getAttribute('aria-label')).toBe('Edit product');

    const selectedSpy = vi.fn();
    const editSpy = vi.fn();
    fixture.componentInstance.selected.subscribe(selectedSpy);
    fixture.componentInstance.editRequested.subscribe(editSpy);

    btn?.click();
    expect(editSpy).toHaveBeenCalledWith(sampleProduct);
    expect(selectedSpy).not.toHaveBeenCalled();
  });

  it('shows PromotionCard floating edit button only when canEdit is true and emits editRequested', () => {
    TestBed.configureTestingModule({
      imports: [PromotionCard],
      providers: [
        provideRouter([]),
        { provide: AuthDialogService, useValue: { open: vi.fn() } },
        {
          provide: EngagementApiService,
          useValue: { reportContent: vi.fn(), toggleLike: vi.fn() },
        },
      ],
    });

    const fixture = TestBed.createComponent(PromotionCard);
    fixture.componentRef.setInput('promotion', samplePromotion);
    fixture.componentRef.setInput('canEdit', false);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('.btn-edit-post')).toBeNull();

    fixture.componentRef.setInput('canEdit', true);
    fixture.detectChanges();

    const btn: HTMLButtonElement | null = fixture.nativeElement.querySelector('.btn-edit-post');
    expect(btn).not.toBeNull();
    expect(btn?.getAttribute('aria-label')).toBe('Edit promotion');

    const selectedSpy = vi.fn();
    const editSpy = vi.fn();
    fixture.componentInstance.selected.subscribe(selectedSpy);
    fixture.componentInstance.editRequested.subscribe(editSpy);

    btn?.click();
    expect(editSpy).toHaveBeenCalledWith(samplePromotion);
    expect(selectedSpy).not.toHaveBeenCalled();
  });

  it('shows StorefrontHero Edit storefront button only when canEdit is true', () => {
    TestBed.configureTestingModule({
      imports: [StorefrontHeroComponent],
      providers: [provideRouter([])],
    });

    const fixture = TestBed.createComponent(StorefrontHeroComponent);
    fixture.componentRef.setInput('title', 'BBG Roasters');
    fixture.componentRef.setInput('canEdit', false);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('.sf-hero__edit-btn')).toBeNull();

    fixture.componentRef.setInput('canEdit', true);
    fixture.detectChanges();

    const btn: HTMLButtonElement | null = fixture.nativeElement.querySelector('.sf-hero__edit-btn');
    expect(btn).not.toBeNull();
    expect(btn?.textContent?.trim()).toContain('Edit storefront');

    const editSpy = vi.fn();
    fixture.componentInstance.editRequested.subscribe(editSpy);
    btn?.click();
    expect(editSpy).toHaveBeenCalledTimes(1);
  });

  it('loads tenant-scoped permissions for the viewed storefront and clears them on logout', async () => {
    const isAuthenticated = signal(true);
    const getPermissions = vi.fn(() =>
      Promise.resolve([
        { scope_type: 'TENANT' as const, role_code: 'TENANT_OWNER', permission_code: 'catalogue.update' },
        { scope_type: 'TENANT' as const, role_code: 'TENANT_OWNER', permission_code: 'business.update' },
      ]),
    );

    TestBed.configureTestingModule({
      providers: [
        StorefrontContextService,
        { provide: AuthService, useValue: { isAuthenticated } },
        { provide: DashboardApiService, useValue: { getPermissions } },
        {
          provide: MarketplaceApiService,
          useValue: {
            getBusiness: () =>
              of({
                status: 'SUCCESS' as const,
                msgArr: [],
                data: {
                  business: {
                    id: 3,
                    tenant_id: 9,
                    business_name: 'BBG Roasters',
                    business_slug: 'bbg-roasters',
                    business_description: null,
                    category_id: null,
                    category_name: null,
                    logo_path: null,
                    cover_image_path: null,
                    city: null,
                    state: null,
                    postal_code: null,
                    whatsapp_enabled: false,
                    accept_online_orders: false,
                  },
                  storefront: {
                    title: 'BBG Roasters',
                    description: null,
                    theme_code: null,
                    show_prices: true,
                    accept_online_orders: false,
                    whatsapp_enabled: false,
                    currency: 'INR',
                  },
                },
              }),
          },
        },
      ],
    });

    const ctx = TestBed.inject(StorefrontContextService);
    await ctx.load('bbg-roasters');
    TestBed.flushEffects();
    await Promise.resolve();

    expect(getPermissions).toHaveBeenCalledWith(9);
    expect(ctx.canEditProducts()).toBe(true);
    expect(ctx.canEditStorefront()).toBe(true);
    expect(ctx.canEditPromotions()).toBe(false);

    isAuthenticated.set(false);
    TestBed.flushEffects();
    expect(ctx.canEditProducts()).toBe(false);
    expect(ctx.canEditStorefront()).toBe(false);
    expect(ctx.tenantPermissions()).toEqual([]);
  });
});
