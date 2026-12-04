import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { EngagementApiService } from '../../core/engagement/engagement-api.service';
import { NotificationService } from '../../core/notifications/notification.service';
import { ProductReviewApiService } from '../../core/reviews/product-review-api.service';
import { WhatsAppService } from '../../core/whatsapp/whatsapp.service';
import { StorefrontBusinessReviewsComponent } from './components/storefront-business-reviews/storefront-business-reviews.component';

describe('Storefront business reviews & WhatsApp lead capture', () => {
  it('renders weighted business rating summary and product-linked review cards', async () => {
    const getBusinessReviews = vi.fn(() =>
      of({
        status: 'SUCCESS' as const,
        msgArr: [],
        data: {
          summary: {
            average_rating: 4.5,
            total_reviews: 2,
            rating_breakdown: { '5': 1, '4': 1, '3': 0, '2': 0, '1': 0 },
          },
          items: [
            {
              id: 101,
              product_id: 42,
              rating: 5,
              review_title: 'Excellent roast',
              review_text: 'Fresh aroma and fast delivery.',
              is_verified_purchase: true,
              helpful_count: 3,
              reviewed_on: '2026-11-20T10:00:00Z',
              author_name: 'Aarav Kulkarni',
              product_name: 'Artisan Filter Coffee',
              product_code: 'SKU-42',
              product_image_url: null,
            },
          ],
          pagination: { page: 1, page_size: 6, total_count: 2, total_pages: 1 },
        },
      }),
    );

    TestBed.configureTestingModule({
      imports: [StorefrontBusinessReviewsComponent],
      providers: [
        provideRouter([]),
        { provide: ProductReviewApiService, useValue: { getBusinessReviews } },
      ],
    });

    const fixture = TestBed.createComponent(StorefrontBusinessReviewsComponent);
    fixture.componentRef.setInput('businessSlug', 'bbg-roasters');
    fixture.componentRef.setInput('businessName', 'BBG Roasters');
    fixture.detectChanges();
    await Promise.resolve();
    await Promise.resolve();
    fixture.detectChanges();

    expect(getBusinessReviews).toHaveBeenCalledWith('bbg-roasters', 1, 6);
    const el: HTMLElement = fixture.nativeElement;
    expect(el.textContent).toContain('4.5');
    expect(el.textContent).toContain('Based on 2 reviews');
    expect(el.textContent).toContain('Artisan Filter Coffee');
    expect(el.textContent).toContain('Verified purchase');
  });

  it('shows polished empty state when no eligible reviews exist', async () => {
    TestBed.configureTestingModule({
      imports: [StorefrontBusinessReviewsComponent],
      providers: [
        provideRouter([]),
        {
          provide: ProductReviewApiService,
          useValue: {
            getBusinessReviews: () =>
              of({
                status: 'SUCCESS' as const,
                msgArr: [],
                data: {
                  summary: {
                    average_rating: null,
                    total_reviews: 0,
                    rating_breakdown: { '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 },
                  },
                  items: [],
                  pagination: { page: 1, page_size: 6, total_count: 0, total_pages: 0 },
                },
              }),
          },
        },
      ],
    });

    const fixture = TestBed.createComponent(StorefrontBusinessReviewsComponent);
    fixture.componentRef.setInput('businessSlug', 'bbg-roasters');
    fixture.detectChanges();
    await Promise.resolve();
    await Promise.resolve();
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('No reviews yet.');
  });

  it('opens lightweight contact capture for anonymous WhatsApp clicks and sends tracking payload', () => {
    try {
      globalThis.sessionStorage?.removeItem('bbg_visitor_contact_v1');
    } catch {
      // Ignore
    }
    const initiateWhatsApp = vi.fn(() =>
      of({
        status: 'SUCCESS' as const,
        msgArr: [],
        data: { whatsapp_url: 'https://wa.me/919876543210?text=Hello', recorded: true },
      }),
    );

    TestBed.configureTestingModule({
      providers: [
        WhatsAppService,
        { provide: AuthService, useValue: { isAuthenticated: signal(false) } },
        { provide: EngagementApiService, useValue: { initiateWhatsApp } },
        { provide: NotificationService, useValue: { error: vi.fn(), info: vi.fn() } },
      ],
    });

    const wa = TestBed.inject(WhatsAppService);
    const openSpy = vi.spyOn(wa, 'openWhatsAppUrl').mockReturnValue(true);

    wa.initiateProductWhatsApp('bbg-roasters', 42, 'product', 'storefront_product_detail');
    expect(wa.pendingCapture()).not.toBeNull();
    expect(initiateWhatsApp).not.toHaveBeenCalled();

    wa.submitCapturedContact({ full_name: 'Neha Sharma', mobile: '+91 9876543210' });
    expect(initiateWhatsApp).toHaveBeenCalledWith(
      expect.objectContaining({
        business_slug: 'bbg-roasters',
        product_id: 42,
        full_name: 'Neha Sharma',
        mobile: '+91 9876543210',
      }),
    );
    expect(openSpy).toHaveBeenCalledWith('https://wa.me/919876543210?text=Hello');
    expect(wa.pendingCapture()).toBeNull();
  });
});
