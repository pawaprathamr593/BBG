import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { BusinessRegistrationApiService } from '../../core/business/business-registration-api.service';
import { PanComplianceApiService } from '../../core/pan/pan-compliance-api.service';
import { BusinessRegistration } from './business-registration';

describe('BusinessRegistration — PAN Compliance', () => {
  let fixture: ComponentFixture<BusinessRegistration>;
  let component: BusinessRegistration;

  const mockAuth = {
    restoreSession: vi.fn().mockResolvedValue(true),
    isAuthenticated: vi.fn().mockReturnValue(true),
    user: vi.fn().mockReturnValue({ id: 1, full_name: 'Owner' }),
    loadProfile: vi.fn().mockResolvedValue(undefined),
    errorMessage: vi.fn((err: unknown) => (err instanceof Error ? err.message : 'Error')),
  };

  const mockBusinessApi = {
    getMyApplications: vi.fn().mockResolvedValue([]),
    saveDraft: vi.fn().mockResolvedValue({
      business_id: 10,
      tenant_id: 201,
      approval_status: 'DRAFT',
    }),
    getActivePlans: vi.fn().mockResolvedValue([
      {
        id: 1,
        plan_code: 'STARTER',
        plan_name: 'Starter Plan',
        price: '999',
        currency: 'INR',
        billing_cycle: 'YEARLY',
        description: 'Starter',
        entitlements: '["Public Digital Storefront"]',
      },
    ]),
  };

  const mockPanApi = {
    getMyBusinessPan: vi.fn().mockResolvedValue({
      current: null,
      history: [],
      requirement: {
        tenant_id: 201,
        requirement_status: 'NOT_REVIEWED',
        reason: null,
        due_on: null,
        requested_on: null,
      },
    }),
    uploadPanDocument: vi.fn().mockResolvedValue({
      object_key: 'tenants/201/pan/pan_card_abc.pdf',
      original_file_name: 'pan.pdf',
      mime_type: 'application/pdf',
      file_size: 1024,
    }),
    saveBusinessPan: vi.fn().mockResolvedValue({
      id: 1,
      tenant_id: 201,
      pan_owner_type: 'BUSINESS',
      pan_masked: 'AB******4F',
      pan_holder_name: null,
      verification_status: 'PENDING',
      submitted_on: '2026-11-30',
    }),
  };

  beforeEach(async () => {
    vi.clearAllMocks();
    await TestBed.configureTestingModule({
      imports: [BusinessRegistration],
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: mockAuth },
        { provide: BusinessRegistrationApiService, useValue: mockBusinessApi },
        { provide: PanComplianceApiService, useValue: mockPanApi },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(BusinessRegistration);
    component = fixture.componentInstance;
    fixture.detectChanges();
  });

  it('allows saving a draft without PAN details', async () => {
    component.form.patchValue({
      business_name: 'Acme Traders',
      business_slug: 'acme-traders',
    });

    const saved = await component.saveDraft();
    expect(saved).toBe(true);
    expect(mockBusinessApi.saveDraft).toHaveBeenCalled();
    expect(mockPanApi.saveBusinessPan).not.toHaveBeenCalled();
  });

  it('blocks final submission when PAN number or document is missing', async () => {
    component.form.patchValue({
      business_name: 'Acme Traders',
      business_slug: 'acme-traders',
      business_email: 'owner@acme.in',
      business_phone: '9876543210',
      address_line_1: '100 Main Rd',
      city: 'Pune',
      state: 'Maharashtra',
      postal_code: '411021',
    });

    await component.continueToPlans();
    expect(component.step()).toBe('details');
    expect(component.panError()).toContain('10-character PAN');
  });

  it('requires holder name for INDIVIDUAL PAN and clears it for BUSINESS PAN', async () => {
    component.form.patchValue({
      business_name: 'Acme Traders',
      business_slug: 'acme-traders',
      business_email: 'owner@acme.in',
      business_phone: '9876543210',
      address_line_1: '100 Main Rd',
      city: 'Pune',
      state: 'Maharashtra',
      postal_code: '411021',
    });
    component.onPanOwnerTypeChange('INDIVIDUAL');
    component.onPanNumberInput('abcde1234f');
    component.panDocumentFile.set(new File(['%PDF-1.4'], 'pan.pdf', { type: 'application/pdf' }));

    await component.continueToPlans();
    expect(component.panError()).toContain('PAN holder name');

    component.onPanOwnerTypeChange('BUSINESS');
    expect(component.panHolderName()).toBe('');

    await component.continueToPlans();
    expect(mockPanApi.uploadPanDocument).toHaveBeenCalled();
    expect(mockPanApi.saveBusinessPan).toHaveBeenCalledWith(
      expect.objectContaining({
        tenant_id: 201,
        pan_owner_type: 'BUSINESS',
        pan_number: 'ABCDE1234F',
      }),
    );
    expect(component.step()).toBe('plans');
  });
});
