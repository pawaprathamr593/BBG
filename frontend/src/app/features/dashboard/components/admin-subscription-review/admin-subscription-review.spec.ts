import { ComponentFixture, TestBed } from '@angular/core/testing';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { AdminSubscriptionReviewComponent } from './admin-subscription-review';
import { AuthService } from '../../../../core/auth/auth.service';
import {
  AdminSubscriptionApiService,
  AdminSubscriptionDetailResponse,
  AdminSubscriptionListItem,
} from '../../../../core/subscription/admin-subscription-api.service';

describe('AdminSubscriptionReviewComponent — Listing, Attachments & Mandatory Reasons', () => {
  let component: AdminSubscriptionReviewComponent;
  let fixture: ComponentFixture<AdminSubscriptionReviewComponent>;
  let mockApi: Partial<AdminSubscriptionApiService>;
  let mockAuth: Partial<AuthService>;

  const pendingItem: AdminSubscriptionListItem = {
    subscription_id: 51,
    tenant_id: 14,
    tenant_code: 'TEN-014',
    tenant_name: 'Kothrud Organics',
    business_id: 14,
    business_name: 'Kothrud Organics',
    owner_user_id: 9,
    owner_name: 'Rohan Joshi',
    owner_email: 'rohan@example.com',
    plan_id: 2,
    plan_code: 'GROWTH_Q',
    plan_name: 'Growth Plan',
    billing_cycle: 'QUARTERLY',
    upgrade_from_subscription_id: 12,
    request_type: 'UPGRADE',
    subscription_status: 'PENDING',
    raw_subscription_status: 'PENDING',
    amount: '999.00',
    currency: 'INR',
    bcn: null,
    starts_on: null,
    ends_on: null,
    approved_on: null,
    approval_reason: null,
    rejection_reason: null,
    created_on: '2026-11-30 10:00:00',
    updated_on: '2026-11-30 12:00:00',
    proof_id: 8,
    payment_reference: 'UTR888999000',
    submitted_on: '2026-11-30 12:00:00',
    latest_proof_review_status: 'PENDING',
    proof_count: 2,
    attachment_count: 1,
    is_resubmission: 1,
    reviewed_on: '2026-11-29 15:00:00',
    latest_decision: 'RESUBMITTED',
  };

  const rejectedItem: AdminSubscriptionListItem = {
    ...pendingItem,
    subscription_id: 44,
    business_name: 'Bavdhan Bakers',
    subscription_status: 'REJECTED',
    raw_subscription_status: 'REJECTED',
    rejection_reason: 'Blurry UPI screenshot.',
    is_resubmission: 0,
    proof_count: 1,
    attachment_count: 0,
  };

  const mockDetail: AdminSubscriptionDetailResponse = {
    subscription: {
      id: 51,
      tenant_id: 14,
      tenant_code: 'TEN-014',
      tenant_name: 'Kothrud Organics',
      tenant_type: 'BUSINESS',
      tenant_status: 'ACTIVE',
      upgrade_from_subscription_id: 12,
      request_type: 'UPGRADE',
      is_resubmission: 1,
      plan_id: 2,
      plan_code: 'GROWTH_Q',
      plan_name: 'Growth Plan',
      billing_cycle: 'QUARTERLY',
      plan_description: 'Growth tier',
      subscription_status: 'PENDING',
      bcn: null,
      starts_on: null,
      ends_on: null,
      approved_on: null,
      approval_reason: null,
      rejection_reason: null,
      amount: '999.00',
      currency: 'INR',
      created_on: '2026-11-30 10:00:00',
      business_id: 14,
      business_name: 'Kothrud Organics',
      business_slug: 'kothrud-organics',
      business_description: 'Fresh organic produce',
      business_email: 'hello@kothrudorganics.in',
      business_phone: '9876543210',
      whatsapp_number: '9876543210',
      address_line_1: 'NDA Pashan Road',
      address_line_2: null,
      city: 'Pune',
      state: 'Maharashtra',
      postal_code: '411021',
      country_code: 'IN',
      business_approval_status: 'APPROVED',
      business_publication_status: 'PUBLISHED',
      owner_user_id: 9,
      owner_name: 'Rohan Joshi',
      owner_email: 'rohan@example.com',
      owner_mobile: '9876543210',
      payment_qr_version: 1,
      payment_payee_name: 'Bavdhan Business Group',
      payment_upi_id: 'payments@bbg',
      payment_qr_file_url: 'https://cdn.bbg.in/qr/v1.png',
      payment_instructions: 'Pay via official UPI',
    },
    current_subscription: {
      id: 12,
      plan_id: 1,
      plan_code: 'BASIC_Q',
      plan_name: 'Basic Plan',
      billing_cycle: 'QUARTERLY',
      subscription_status: 'ACTIVE',
      amount: '499.00',
      currency: 'INR',
      bcn: 'BCN-2702-01-00012',
      starts_on: '2026-09-01 00:00:00',
      ends_on: '2026-12-01 00:00:00',
    },
    proofs: [
      {
        id: 8,
        payment_reference: 'UTR888999000',
        proof_file_url: 'https://cdn.bbg.in/proofs/latest.png',
        submitted_on: '2026-11-30 12:00:00',
        reviewed_by: null,
        reviewed_on: null,
        review_status: 'PENDING',
        review_notes: null,
        is_latest: true,
      },
      {
        id: 5,
        payment_reference: 'UTR000111',
        proof_file_url: 'https://cdn.bbg.in/proofs/old.png',
        submitted_on: '2026-11-29 10:00:00',
        reviewed_by: 1,
        reviewed_on: '2026-11-29 15:00:00',
        review_status: 'REJECTED',
        review_notes: 'Wrong screenshot uploaded.',
        is_latest: false,
      },
    ],
    attachments: [
      {
        id: 3,
        tenant_id: 14,
        subscription_id: 51,
        review_history_id: 20,
        original_file_name: 'bank-ledger-check.pdf',
        file_url: 'https://cdn.bbg.in/admin-att/3.pdf',
        mime_type: 'application/pdf',
        file_size_bytes: 204800,
        attachment_note: 'Bank statement verification extract',
        uploaded_by: 1,
        uploader_name: 'Platform Admin',
        uploaded_on: '2026-11-29 14:55:00',
      },
    ],
    review_history: [
      {
        id: 21,
        payment_proof_id: 8,
        decision: 'RESUBMITTED',
        review_reason: 'Owner resubmitted revised payment proof · Ref: UTR888999000',
        reviewer_user_id: 9,
        reviewer_name: 'Rohan Joshi',
        reviewed_on: '2026-11-30 12:00:00',
        attachments: [],
      },
      {
        id: 20,
        payment_proof_id: 5,
        decision: 'REJECTED',
        review_reason: 'Wrong screenshot uploaded.',
        reviewer_user_id: 1,
        reviewer_name: 'Platform Admin',
        reviewed_on: '2026-11-29 15:00:00',
        attachments: [],
      },
    ],
  };

  beforeEach(async () => {
    mockAuth = {
      errorMessage: vi.fn((err: unknown) => (err instanceof Error ? err.message : String(err))),
    };

    mockApi = {
      listPlans: vi.fn().mockResolvedValue([
        {
          id: 1,
          plan_code: 'BASIC_Q',
          plan_name: 'Basic Plan',
          billing_cycle: 'QUARTERLY',
          price: '499.00',
          currency: 'INR',
          plan_status: 'ACTIVE',
        },
        {
          id: 2,
          plan_code: 'GROWTH_Q',
          plan_name: 'Growth Plan',
          billing_cycle: 'QUARTERLY',
          price: '999.00',
          currency: 'INR',
          plan_status: 'ACTIVE',
        },
      ]),
      listSubscriptions: vi.fn().mockResolvedValue({
        items: [pendingItem, rejectedItem],
        pagination: { page: 1, page_size: 15, total: 2 },
      }),
      getSubscriptionDetail: vi.fn().mockResolvedValue(mockDetail),
      uploadReviewAttachment: vi.fn().mockResolvedValue({
        id: 4,
        tenant_id: 14,
        subscription_id: 51,
        review_history_id: null,
        original_file_name: 'statement-match.png',
        file_url: 'https://cdn.bbg.in/admin-att/4.png',
        mime_type: 'image/png',
        file_size_bytes: 10240,
        attachment_note: 'Verified credit entry',
        uploaded_by: 1,
        uploader_name: 'Platform Admin',
        uploaded_on: '2026-12-01 11:00:00',
      }),
      stageAttachmentUpload: vi
        .fn()
        .mockResolvedValue('tenants/14/subscription-review-attachments/51/abcd1234.png'),
      approveSubscription: vi.fn().mockResolvedValue({
        subscription_id: 51,
        subscription_status: 'ACTIVE',
        bcn: 'BCN-270302-00051',
      }),
      rejectSubscription: vi.fn().mockResolvedValue({
        subscription_id: 51,
        subscription_status: 'REJECTED',
      }),
    };

    await TestBed.configureTestingModule({
      imports: [AdminSubscriptionReviewComponent],
      providers: [
        { provide: AdminSubscriptionApiService, useValue: mockApi },
        { provide: AuthService, useValue: mockAuth },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminSubscriptionReviewComponent);
    fixture.componentRef.setInput('canApprove', true);
    component = fixture.componentInstance;
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();
  });

  it('displays pending, resubmitted, and rejected subscriptions in the admin listing', () => {
    const text = (fixture.nativeElement as HTMLElement).textContent ?? '';
    expect(text).toContain('Kothrud Organics');
    expect(text).toContain('RESUBMITTED');
    expect(text).toContain('Bavdhan Bakers');
    expect(text).toContain('Blurry UPI screenshot.');
  });

  it('opens structured review drawer showing owner proofs separately from admin supporting attachments and history', async () => {
    await component.openReview(51);
    fixture.detectChanges();

    const text = (fixture.nativeElement as HTMLElement).textContent ?? '';
    expect(text).toContain('Resubmitted Request');
    expect(text).toContain('CURRENT / PREVIOUS SUBSCRIPTION');
    expect(text).toContain('REQUESTED SUBSCRIPTION');
    expect(text).toContain('Latest Owner Receipt');
    expect(text).toContain('Earlier Owner Receipt');
    expect(text).not.toContain('Tenant #14');
    expect(text).not.toContain('(#51)');
    expect(text).toContain('bank-ledger-check.pdf');
    expect(text).toContain('Wrong screenshot uploaded.');
  });

  it('allows uploading a separate admin supporting attachment without overwriting owner proofs', async () => {
    await component.openReview(51);
    fixture.detectChanges();

    const adminFile = new File(['png-bytes'], 'statement-match.png', { type: 'image/png' });
    component.attachmentFile.set(adminFile);
    component.attachmentNote.set('Verified credit entry');

    await component.uploadSupportingAttachment();

    expect(mockApi.uploadReviewAttachment).toHaveBeenCalledWith(
      51,
      adminFile,
      'Verified credit entry',
    );
  });

  it('requires a mandatory reason and confirmation before approving or rejecting', async () => {
    await component.openReview(51);
    fixture.detectChanges();

    // Missing approval reason is blocked
    component.requestDecisionConfirmation();
    expect(component.awaitingDecisionConfirm()).toBe(false);
    expect(component.detailError()).toContain('approval reason');
    expect(mockApi.approveSubscription).not.toHaveBeenCalled();

    // Valid approval reason enters confirmation and approves with recorded reason
    component.decisionReason.set('Verified UTR888999000 against HDFC bank statement.');
    component.requestDecisionConfirmation();
    expect(component.awaitingDecisionConfirm()).toBe(true);

    await component.executeConfirmedDecision();
    expect(mockApi.approveSubscription).toHaveBeenCalledWith(
      expect.objectContaining({
        subscription_id: 51,
        reason: 'Verified UTR888999000 against HDFC bank statement.',
      }),
    );

    // Switch to reject mode: missing rejection reason is blocked
    component.switchDecisionMode('reject');
    component.decisionReason.set('   ');
    component.requestDecisionConfirmation();
    expect(component.awaitingDecisionConfirm()).toBe(false);
    expect(component.detailError()).toContain('rejection reason');
    expect(mockApi.rejectSubscription).not.toHaveBeenCalled();
  });

  it('hides approval, rejection, and attachment upload controls when admin lacks subscription.approve permission', async () => {
    fixture.componentRef.setInput('canApprove', false);
    await component.openReview(51);
    fixture.detectChanges();

    const el: HTMLElement = fixture.nativeElement;
    expect(el.querySelector('.decision-panel')).toBeNull();
    expect(el.querySelector('.attachment-upload-box')).toBeNull();
  });
});
