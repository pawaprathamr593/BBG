import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { CustomerAddressService } from './customer-address.service';

describe('CustomerAddressService', () => {
  let service: CustomerAddressService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [CustomerAddressService, provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(CustomerAddressService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('lists addresses within the selected tenant context', async () => {
    const resultPromise = service.list(12);
    const request = http.expectOne('/api/v1/customers/addresses/list');
    expect(request.request.method).toBe('POST');
    expect(request.request.body).toEqual({
      customerParam: { actionType: 'listMyAddresses', actionData: { tenant_id: 12 } },
    });
    const result = { items: [] };
    request.flush({ status: 'SUCCESS', msgArr: [], data: result });
    await expect(resultPromise).resolves.toEqual(result);
  });

  it('creates an address using only the customer address contract', async () => {
    const address = { address_line_1: '12 Market Road', city: 'Pune', country_code: 'IN' };
    const resultPromise = service.create(12, address);
    const request = http.expectOne('/api/v1/customers/addresses/create');
    expect(request.request.body).toEqual({
      customerParam: { actionType: 'createMyAddress', actionData: { ...address, tenant_id: 12 } },
    });
    request.flush({ status: 'SUCCESS', msgArr: [], data: { id: 31 } });
    await expect(resultPromise).resolves.toEqual({ id: 31 });
  });

  it('requires both tenant and address IDs for update and delete', async () => {
    await expect(service.update(0, 31, { address_line_1: 'New address' })).rejects.toThrow();
    await expect(service.delete(12, 0)).rejects.toThrow();
    http.expectNone('/api/v1/customers/addresses/update');
    http.expectNone('/api/v1/customers/addresses/delete');
  });

  it('updates an address with its tenant and address identifiers', async () => {
    const address = { address_line_1: 'Updated Road', city: 'Pune' };
    const resultPromise = service.update(12, 31, address);
    const request = http.expectOne('/api/v1/customers/addresses/update');
    expect(request.request.body).toEqual({
      customerParam: {
        actionType: 'updateMyAddress',
        actionData: { ...address, tenant_id: 12, address_id: 31 },
      },
    });
    request.flush({ status: 'SUCCESS', msgArr: [], data: { id: 31 } });
    await expect(resultPromise).resolves.toEqual({ id: 31 });
  });

  it('soft-deletes an address through the registered delete action', async () => {
    const resultPromise = service.delete(12, 31);
    const request = http.expectOne('/api/v1/customers/addresses/delete');
    expect(request.request.body).toEqual({
      customerParam: {
        actionType: 'deleteMyAddress',
        actionData: { tenant_id: 12, address_id: 31 },
      },
    });
    request.flush({ status: 'SUCCESS', msgArr: [], data: { id: 31 } });
    await expect(resultPromise).resolves.toEqual({ id: 31 });
  });

  it('sets the default address through the registered customer action', async () => {
    const resultPromise = service.setDefault(12, 31);
    const request = http.expectOne('/api/v1/customers/addresses/default');
    expect(request.request.body).toEqual({
      customerParam: { actionType: 'setDefaultAddress', actionData: { tenant_id: 12, address_id: 31 } },
    });
    request.flush({ status: 'SUCCESS', msgArr: [], data: { id: 31 } });
    await expect(resultPromise).resolves.toEqual({ id: 31 });
  });

  it('surfaces backend failures without treating them as success', async () => {
    const resultPromise = service.list(12);
    http.expectOne('/api/v1/customers/addresses/list')
      .flush({ status: 'FAILED', msgArr: ['Tenant is not eligible.'], data: [] });
    await expect(resultPromise).rejects.toThrow('Tenant is not eligible.');
  });
});
