import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router } from '@angular/router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { BusinessSubscriptionManagement } from './business-subscription-management';
import { AuthService } from '../../core/auth/auth.service';
import {
  ApplicationSubscription,
  BusinessRegistrationApiService,
  SubscriptionPlan,
} from '../../core/business/business-registration-api.service';

describe('BusinessSubscriptionManagement — Staged Checkout, Cancellation & Rejected Resubmission', () => {
  let component: BusinessSubscriptionManagement;
  let fixture: ComponentFixture<BusinessSubscriptionManagement>;
  let mockAuth: Partial<AuthService>;
  let mockApi: Partial<BusinessRegistrationApiService>;
  let mockRouter: Partial<Router>;

  const mockActiveSubscription: ApplicationSubscription = {
    id: 10,
    tenant_id: 201,
    plan_id: 2,
    plan_name: 'Growth Merchant Plan',
    plan_code: 'GROWTH_M',
    amount: '499.00',
    currency: 'INR',
    billing_cycle: 'MONTHLY',
    subscription_status: 'ACTIVE',
    starts_on: '2026-11-01',
    ends_on: '2026-12-01',
    bcn: 'BCN-PUN-002',
    plan_description: 'For scaling retail operations with digital storefront.',
    plan_entitlements:
      'BUSINESS_LISTING=TRUE;STOREFRONT_ACCESS=TRUE;PRODUCT_MANAGEMENT=TRUE;PRODUCT_LIMIT=50;DAILY_PROMOTION_LIMIT=3;SEO_SUGGESTIONS=FALSE;ADVANCED_ANALYTICS=0;SUPPORT_LEVEL=none',
    created_on: '2026-11-01 10:00:00',
    payment_payee_name: 'Bavdhan Business Group',
    payment_upi_id: 'payments@bbg',
    payment_qr_url: null,
    payment_instructions: 'Pay via UPI',
  };

  const mockPlans: SubscriptionPlan[] = [
    {
      id: 1,
      plan_code: 'BASIC_M',
      plan_name: 'Basic Directory Plan',
      price: '199.00',
      currency: 'INR',
      billing_cycle: 'MONTHLY',
      description: 'Standard business presence.',
      entitlements:
        'BUSINESS_LISTING=TRUE;STOREFRONT_ACCESS=0;DAILY_PROMOTION_LIMIT=0;PRODUCT_LIMIT=0;SEO_SUGGESTIONS=false',
    },
    {
      id: 2,
      plan_code: 'GROWTH_M',
      plan_name: 'Growth Merchant Plan',
      price: '499.00',
      currency: 'INR',
      billing_cycle: 'MONTHLY',
      description: 'For scaling retail operations.',
      entitlements:
        'BUSINESS_LISTING=TRUE;STOREFRONT_ACCESS=TRUE;PRODUCT_MANAGEMENT=TRUE;DAILY_PROMOTION_LIMIT=3;PRODUCT_LIMIT=50;ADVANCED_ANALYTICS=0',
    },
    {
      id: 3,
      plan_code: 'ENTERPRISE_M',
      plan_name: 'Enterprise Showcase Plan',
      price: '1499.00',
      currency: 'INR',
      billing_cycle: 'MONTHLY',
      description: 'Full capabilities for premier merchants.',
      entitlements:
        'BUSINESS_LISTING=TRUE;STOREFRONT_ACCESS=TRUE;PRODUCT_MANAGEMENT=TRUE;DAILY_PROMOTION_LIMIT=10;SEO_SUGGESTIONS=TRUE;ADVANCED_ANALYTICS=TRUE;SUPPORT_LEVEL=Priority 24/7',
    },
  ];

  beforeEach(async () => {
    mockAuth = {
      restoreSession: vi.fn().mockResolvedValue(true),
      errorMessage: vi.fn((err: unknown) => (err instanceof Error ? err.message : String(err))),
    };

    mockApi = {
      listOwnedSubscriptions: vi.fn().mockResolvedValue([mockActiveSubscription]),
      getActivePlans: vi.fn().mockResolvedValue(mockPlans),
      getCurrentApplicationSubscription: vi.fn().mockResolvedValue(null),
      getPaymentInstructions: vi.fn().mockResolvedValue({
        payment_payee_name: 'Bavdhan Business Group',
        payment_upi_id: 'payments@bbg',
        payment_qr_url: 'https://cdn.bbg.in/qr/bbg-pay.png',
        payment_instructions: 'Scan official QR code and upload receipt.',
      }),
      getSubscriptionDetail: vi.fn().mockImplementation((_tenantId: number, subId: number) =>
        Promise.resolve({
          ...mockActiveSubscription,
          id: subId,
          proofs: [
            {
              id: 1,
              payment_reference: 'UTR123456789012',
              proof_file_url: 'https://cdn.bbg.in/receipts/proof-1.jpg',
              submitted_on: '2026-11-01 10:15:00',
              review_status: 'VERIFIED',
              review_notes: 'Verified via bank statement.',
            },
          ],
          review_history: [
            {
              id: 10,
              decision: 'APPROVED',
              review_reason: 'Verified via bank statement.',
              reviewed_on: '2026-11-01 11:00:00',
            },
          ],
        }),
      ),
      submitStagedSubscriptionCheckout: vi.fn().mockResolvedValue({
        tenant_id: 201,
        replaces_subscription_id: 10,
        proof_id: 42,
        subscription: {
          ...mockActiveSubscription,
          id: 88,
          plan_id: 3,
          plan_name: 'Enterprise Showcase Plan',
          amount: '1499.00',
          subscription_status: 'PENDING',
          created_on: '2026-12-01 11:30:00',
        },
      }),
      requestApplicationSubscriptionRenewal: vi.fn(),
      requestApplicationSubscriptionUpgrade: vi.fn(),
      uploadApplicationPaymentProof: vi.fn().mockResolvedValue(undefined),
      cancelApplicationSubscription: vi.fn().mockResolvedValue(undefined),
    };

    mockRouter = {
      navigate: vi.fn().mockResolvedValue(true),
    };

    await TestBed.configureTestingModule({
      imports: [BusinessSubscriptionManagement],
      providers: [
        { provide: AuthService, useValue: mockAuth },
        { provide: BusinessRegistrationApiService, useValue: mockApi },
        { provide: Router, useValue: mockRouter },
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              queryParamMap: {
                get: (key: string) => (key === 'tenant_id' ? '201' : null),
              },
            },
          },
        },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(BusinessSubscriptionManagement);
    component = fixture.componentInstance;
    await component.ngOnInit();
    fixture.detectChanges();
  });

  it('restores session and redirects to login if unauthenticated', async () => {
    vi.mocked(mockAuth.restoreSession!).mockResolvedValueOnce(false);
    const unauthFixture = TestBed.createComponent(BusinessSubscriptionManagement);
    const unauthComp = unauthFixture.componentInstance;
    await unauthComp.ngOnInit();

    expect(mockRouter.navigate).toHaveBeenCalledWith(['/login'], {
      queryParams: { returnUrl: '/business/subscriptions?tenant_id=201' },
    });
  });

  it('renders current active plan with validity dates and positive entitlements only', () => {
    fixture.detectChanges();
    const el: HTMLElement = fixture.nativeElement;

    expect(el.querySelector('.current-plan-card h2')?.textContent).toContain(
      'Growth Merchant Plan',
    );
    const datesLine = el.querySelector('.plan-dates-line');
    expect(datesLine?.textContent).toContain('Started: 2026-11-01');
    expect(datesLine?.textContent).toContain('Valid until: 2026-12-01');

    const featureItems = Array.from(
      el.querySelectorAll('.current-plan-card .features-checklist li'),
    ).map((li) => li.textContent?.trim());

    expect(featureItems.some((f) => f?.includes('Verified Business Listing'))).toBe(true);
    expect(featureItems.some((f) => f?.includes('Public Digital Storefront'))).toBe(true);
    expect(featureItems.some((f) => f?.toLowerCase().includes('seo'))).toBe(false);
    expect(featureItems.some((f) => f?.toLowerCase().includes('false'))).toBe(false);
  });

  it('clicking Renew Subscription or Upgrade Plan opens staged drawer WITHOUT creating any DB request', () => {
    expect(component.drawerOpen()).toBe(false);

    // 1. Renew Subscription button
    const renewBtn: HTMLButtonElement = fixture.nativeElement.querySelector(
      '.renew-action-side .btn-primary',
    );
    renewBtn.click();
    fixture.detectChanges();

    expect(component.drawerOpen()).toBe(true);
    expect(component.drawerStep()).toBe('select');
    expect(component.drawerMode()).toBe('renewal');
    expect(component.selectedPlan()?.id).toBe(2);
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();
    expect(mockApi.requestApplicationSubscriptionRenewal).not.toHaveBeenCalled();
    expect(mockApi.requestApplicationSubscriptionUpgrade).not.toHaveBeenCalled();

    // 2. Switching plan in Stage 1 and advancing to Stage 2 still creates ZERO DB records
    const enterprisePlan = mockPlans.find((p) => p.id === 3)!;
    component.selectPlanInDrawer(enterprisePlan);
    component.proceedToCheckoutReview();
    fixture.detectChanges();

    expect(component.drawerStep()).toBe('review');
    expect(component.selectedPlan()?.id).toBe(3);
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();

    // 3. Closing / abandoning checkout discards local state and creates no request
    component.drawerReference.set('TEMP_UTR');
    component.closeDrawer();
    fixture.detectChanges();

    expect(component.drawerOpen()).toBe(false);
    expect(component.selectedPlan()).toBeNull();
    expect(component.drawerReference()).toBe('');
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();

    // 4. Clicking Upgrade Plan button on hero card opens drawer with zero DB writes
    const upgradeBtn: HTMLButtonElement = fixture.nativeElement.querySelector(
      '.renew-action-side .btn-upgrade-outline',
    );
    upgradeBtn.click();
    fixture.detectChanges();
    expect(component.drawerOpen()).toBe(true);
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();
  });

  it('blocks final submission when payment proof is missing, oversized, or invalid MIME', async () => {
    component.openUpgradeDrawer(mockPlans[2]);
    component.proceedToCheckoutReview();
    fixture.detectChanges();

    // Missing proof
    await component.submitDrawerPayment();
    expect(component.drawerError()).toContain('payment receipt');
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();

    // Oversized (>10MB)
    const largeFile = new File(['x'], 'large.png', { type: 'image/png' });
    Object.defineProperty(largeFile, 'size', { value: 11 * 1024 * 1024 });
    component.drawerProofFile.set(largeFile);
    await component.submitDrawerPayment();
    expect(component.drawerError()).toContain('10MB');
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();

    // Invalid MIME
    const badFile = new File(['dummy'], 'bad.exe', { type: 'application/x-msdownload' });
    component.drawerProofFile.set(badFile);
    await component.submitDrawerPayment();
    expect(component.drawerError()).toContain('JPG, PNG, WebP or PDF');
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();
  });

  it('submits staged checkout once, prevents double-click duplicates, and keeps active subscription unchanged', async () => {
    component.openUpgradeDrawer(mockPlans[2]);
    component.proceedToCheckoutReview();

    const receipt = new File(['valid-image'], 'receipt.png', { type: 'image/png' });
    component.drawerProofFile.set(receipt);
    component.drawerReference.set('UTR9988776655');

    // Simulate double-click while first request is in flight
    const firstSubmit = component.submitDrawerPayment();
    const secondSubmit = component.submitDrawerPayment();
    await Promise.all([firstSubmit, secondSubmit]);
    fixture.detectChanges();

    expect(mockApi.submitStagedSubscriptionCheckout).toHaveBeenCalledTimes(1);
    expect(mockApi.submitStagedSubscriptionCheckout).toHaveBeenCalledWith(
      201,
      3,
      receipt,
      'UTR9988776655',
      10,
    );
    expect(component.lastSubmittedSummary()?.id).toBe(88);
    expect(component.activeSubscription()?.id).toBe(10);
    expect(component.activeSubscription()?.plan_name).toBe('Growth Merchant Plan');
  });

  it('never silently cancels an existing pending request and requires explicit confirmation to cancel', async () => {
    const pendingSub: ApplicationSubscription = {
      ...mockActiveSubscription,
      id: 99,
      plan_id: 3,
      plan_name: 'Enterprise Showcase Plan',
      subscription_status: 'PENDING',
    };
    component.subscriptions.set([mockActiveSubscription, pendingSub]);
    fixture.detectChanges();

    // Attempting to submit another plan while #99 is pending must NOT cancel #99
    component.openRenewalDrawer(mockActiveSubscription);
    const receipt = new File(['img'], 'receipt.jpg', { type: 'image/jpeg' });
    component.drawerProofFile.set(receipt);
    await component.submitDrawerPayment();

    expect(mockApi.cancelApplicationSubscription).not.toHaveBeenCalled();
    expect(mockApi.submitStagedSubscriptionCheckout).not.toHaveBeenCalled();
    expect(component.drawerError()).toContain('already awaiting review');
    expect(fixture.nativeElement.textContent).not.toContain('#99');

    component.closeDrawer();
    fixture.detectChanges();

    // Clicking Cancel Request prompts confirmation first before calling cancel API
    const cancelBtn: HTMLButtonElement =
      fixture.nativeElement.querySelector('.btn-cancel-pending');
    cancelBtn.click();
    fixture.detectChanges();

    expect(component.confirmingCancelId()).toBe(99);
    expect(mockApi.cancelApplicationSubscription).not.toHaveBeenCalled();

    const confirmBtn: HTMLButtonElement =
      fixture.nativeElement.querySelector('.btn-cancel-confirm');
    confirmBtn.click();
    await fixture.whenStable();

    expect(mockApi.cancelApplicationSubscription).toHaveBeenCalledWith(201, 99);
  });

  it('keeps ALL rejected subscriptions visible even when a pending request exists and preserves history on resubmission', async () => {
    const pendingSub: ApplicationSubscription = {
      ...mockActiveSubscription,
      id: 105,
      subscription_status: 'PENDING',
    };
    const latestRejected: ApplicationSubscription = {
      ...mockActiveSubscription,
      id: 102,
      plan_name: 'Enterprise Showcase Plan',
      subscription_status: 'REJECTED',
      rejection_reason: 'UTR number did not match bank credit.',
      latest_reviewed_on: '2026-11-29 14:00:00',
    };
    const olderRejected: ApplicationSubscription = {
      ...mockActiveSubscription,
      id: 95,
      plan_name: 'Basic Directory Plan',
      subscription_status: 'REJECTED',
      rejection_reason: 'Screenshot was cropped and missing date.',
      latest_reviewed_on: '2026-11-15 09:30:00',
    };

    component.subscriptions.set([mockActiveSubscription, pendingSub, latestRejected, olderRejected]);
    fixture.detectChanges();

    // Both rejected cards MUST be rendered even though pendingSub exists!
    const rejectedCards = Array.from<HTMLElement>(
      fixture.nativeElement.querySelectorAll('.rejected-request-card'),
    );
    expect(rejectedCards.length).toBe(2);
    expect(rejectedCards[0].textContent).toContain('UTR number did not match bank credit.');
    expect(rejectedCards[1].textContent).toContain('Screenshot was cropped and missing date.');

    // Remove pendingSub so owner can resubmit #102 with an updated plan & receipt
    component.subscriptions.set([mockActiveSubscription, latestRejected, olderRejected]);
    vi.mocked(mockApi.getSubscriptionDetail!).mockResolvedValueOnce({
      ...latestRejected,
      proofs: [
        {
          id: 5,
          payment_reference: 'OLD_UTR_1',
          proof_file_url: 'https://cdn.bbg.in/receipts/old.jpg',
          submitted_on: '2026-11-28 10:00:00',
          review_status: 'REJECTED',
          review_notes: 'UTR number did not match bank credit.',
        },
      ],
      review_history: [
        {
          id: 21,
          decision: 'REJECTED',
          review_reason: 'UTR number did not match bank credit.',
          reviewed_on: '2026-11-29 14:00:00',
        },
      ],
    });

    await component.openDetail(latestRejected);
    fixture.detectChanges();

    const el: HTMLElement = fixture.nativeElement;
    expect(el.textContent).toContain('UTR number did not match bank credit.');
    expect(el.textContent).toContain('OLD_UTR_1');
    expect(el.textContent).toContain('Review History');

    // Switch plan to Plan 3 and resubmit WITHOUT cancelling rejected subscription #102
    const revisedFile = new File(['revised'], 'revised.pdf', { type: 'application/pdf' });
    component.resubmitPlanId.set(3);
    component.resubmitReference.set('NEW_UTR_999');
    component.resubmitProofFile.set(revisedFile);

    await component.submitResubmittedProof();

    expect(mockApi.cancelApplicationSubscription).not.toHaveBeenCalled();
    expect(mockApi.uploadApplicationPaymentProof).toHaveBeenCalledWith(
      null,
      201,
      102,
      revisedFile,
      'NEW_UTR_999',
      3,
    );
  });
});
