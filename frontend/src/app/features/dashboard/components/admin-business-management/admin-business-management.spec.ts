import { ComponentFixture, TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import {
  AdminBusinessApiService,
  AdminBusinessDetail,
  AdminBusinessListItem,
  AdminBusinessListResponse,
} from '../../../../core/business/admin-business-api.service';
import { AdminBusinessManagementComponent } from './admin-business-management';

describe('AdminBusinessManagementComponent', () => {
  let fixture: ComponentFixture<AdminBusinessManagementComponent>;
  let component: AdminBusinessManagementComponent;
  let apiMock: {
    listBusinesses: ReturnType<typeof vi.fn>;
    getBusinessDetail: ReturnType<typeof vi.fn>;
    listCategories: ReturnType<typeof vi.fn>;
    approveBusiness: ReturnType<typeof vi.fn>;
    rejectBusiness: ReturnType<typeof vi.fn>;
    reopenBusiness: ReturnType<typeof vi.fn>;
    terminateBusiness: ReturnType<typeof vi.fn>;
    reactivateBusiness: ReturnType<typeof vi.fn>;
  };

  const sampleItems: AdminBusinessListItem[] = [
    {
      business_id: 101,
      tenant_id: 501,
      tenant_code: 'BBG-ACME-01',
      tenant_name: 'Acme Fresh Foods',
      tenant_status: 'ACTIVE',
      business_name: 'Acme Fresh Foods',
      business_slug: 'acme-fresh-foods',
      category_name: 'Groceries',
      business_email: 'hello@acmefresh.in',
      business_phone: '9876543210',
      owner_name: 'Aarav Sharma',
      approval_status: 'APPROVED',
      publication_status: 'PUBLISHED',
      city: 'Pune',
      state: 'Maharashtra',
      created_on: '2026-11-01 10:00:00',
      updated_on: '2026-11-15 12:30:00',
    },
    {
      business_id: 102,
      tenant_id: 502,
      tenant_code: 'BBG-NOVA-02',
      tenant_name: 'Nova Organics',
      tenant_status: 'PENDING',
      business_name: 'Nova Organics',
      business_slug: 'nova-organics',
      category_name: 'Organic',
      business_email: 'contact@novaorganics.in',
      owner_name: 'Priya Nair',
      approval_status: 'PENDING',
      publication_status: 'DRAFT',
      city: 'Bengaluru',
      state: 'Karnataka',
      created_on: '2026-11-20 09:00:00',
      updated_on: '2026-11-20 09:00:00',
    },
    {
      business_id: 103,
      tenant_id: 503,
      tenant_code: 'BBG-OLD-03',
      tenant_name: 'Legacy Mart',
      tenant_status: 'TERMINATED',
      business_name: 'Legacy Mart',
      business_slug: 'legacy-mart',
      category_name: 'Retail',
      business_email: 'ops@legacymart.in',
      owner_name: 'Rohan Mehta',
      approval_status: 'APPROVED',
      publication_status: 'DRAFT',
      city: 'Mumbai',
      state: 'Maharashtra',
      created_on: '2026-10-05 14:00:00',
      updated_on: '2026-11-25 16:00:00',
    },
  ];

  const sampleListResponse: AdminBusinessListResponse = {
    items: sampleItems,
    pagination: { page: 1, page_size: 15, total: 3 },
    counts: { all: 3, pending: 1, active: 1, approved: 2, rejected: 0, terminated: 1, draft: 0 },
  };

  const sampleDetail: AdminBusinessDetail = {
    ...sampleItems[0],
    id: 101,
    business_description: 'Fresh local groceries delivered daily.',
    address_line_1: '42 FC Road',
    postal_code: '411004',
    country_code: 'IN',
    approved_by_name: 'Platform Super Admin',
    approved_on: '2026-11-02 11:00:00',
    subscription_summary: {
      subscription_id: 88,
      plan_id: 3,
      plan_name: 'Growth Plan',
      billing_cycle: 'QUARTERLY',
      amount: 2999,
      currency: 'INR',
      bcn: 'BBG-2026-00088',
      starts_on: '2026-11-02 00:00:00',
      ends_on: '2027-02-02 00:00:00',
      subscription_status: 'ACTIVE',
    },
    audit_history: [
      {
        action_type: 'APPROVE',
        actor_name: 'Platform Super Admin',
        occurred_on: '2026-11-02 11:00:00',
        previous_approval_status: 'PENDING',
        new_approval_status: 'APPROVED',
        previous_tenant_status: 'PENDING',
        new_tenant_status: 'ACTIVE',
        reason: 'Verified documents',
      },
    ],
  };

  beforeEach(async () => {
    apiMock = {
      listBusinesses: vi.fn().mockResolvedValue(sampleListResponse),
      getBusinessDetail: vi.fn().mockResolvedValue(sampleDetail),
      listCategories: vi.fn().mockResolvedValue([{ id: 1, category_name: 'Groceries' }]),
      approveBusiness: vi.fn().mockResolvedValue({ approval_status: 'APPROVED' }),
      rejectBusiness: vi.fn().mockResolvedValue({ approval_status: 'REJECTED' }),
      reopenBusiness: vi.fn().mockResolvedValue({ approval_status: 'PENDING' }),
      terminateBusiness: vi.fn().mockResolvedValue({ tenant_status: 'TERMINATED' }),
      reactivateBusiness: vi.fn().mockResolvedValue({ tenant_status: 'ACTIVE' }),
    };

    await TestBed.configureTestingModule({
      imports: [AdminBusinessManagementComponent],
      providers: [{ provide: AdminBusinessApiService, useValue: apiMock }],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminBusinessManagementComponent);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('canApprove', true);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();
  });

  it('loads all businesses across lifecycle statuses without exposing internal DB IDs', () => {
    expect(apiMock.listBusinesses).toHaveBeenCalledWith(
      expect.objectContaining({ status: 'ALL', page: 1, page_size: 15 }),
    );
    const text = fixture.nativeElement.textContent as string;
    expect(text).toContain('Acme Fresh Foods');
    expect(text).toContain('Nova Organics');
    expect(text).toContain('Legacy Mart');
    expect(text).toContain('BBG-ACME-01');
    expect(text).not.toContain('#101');
    expect(text).not.toContain('Tenant #501');
  });

  it('switches between Table and Card views while preserving filters and loaded records', () => {
    component.searchFilter.set('Acme');
    component.setViewMode('table');
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('.abm-table')).toBeTruthy();

    component.setViewMode('grid');
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('.abm-card-grid')).toBeTruthy();
    expect(component.searchFilter()).toBe('Acme');
    expect(component.items().length).toBe(3);
  });

  it('opens structured business details drawer with subscription summary and audit history', async () => {
    await component.openDetailDrawer(sampleItems[0]);
    fixture.detectChanges();

    expect(apiMock.getBusinessDetail).toHaveBeenCalledWith(101);
    expect(component.detailDrawerOpen()).toBe(true);
    const text = fixture.nativeElement.textContent as string;
    expect(text).toContain('Growth Plan');
    expect(text).toContain('BBG-2026-00088');
    expect(text).toContain('Approved business');
    expect(text).toContain('Verified documents');
  });

  it('requires a mandatory termination reason and calls terminateBusiness', async () => {
    component.openActionDrawer('terminate', sampleItems[0]);
    fixture.detectChanges();

    // Attempting submit without reason should set validation error and NOT call API
    await component.confirmAction();
    expect(apiMock.terminateBusiness).not.toHaveBeenCalled();
    expect(component.actionError()).toContain('termination reason');

    // Provide reason and confirm
    component.actionReason.set('Repeated policy breach');
    await component.confirmAction();
    expect(apiMock.terminateBusiness).toHaveBeenCalledWith(101, 'Repeated policy breach');
  });

  it('allows reactivating a terminated business', async () => {
    expect(component.canReactivateItem(sampleItems[2])).toBe(true);
    expect(component.canTerminateItem(sampleItems[2])).toBe(false);

    component.openActionDrawer('reactivate', sampleItems[2]);
    component.actionReason.set('Resolved compliance review');
    await component.confirmAction();
    expect(apiMock.reactivateBusiness).toHaveBeenCalledWith(103, 'Resolved compliance review');
  });
});
