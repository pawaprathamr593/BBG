import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { ApiError } from '../../core/http/api-error';
import { ApiService } from '../../core/http/api.service';
import { ApiEnvelope } from '../../core/http/api.models';

export interface CustomerAddress {
  id: number;
  address_label: string;
  recipient_name: string;
  mobile: string;
  address_line_1: string;
  address_line_2: string;
  city: string;
  state: string;
  postal_code: string;
  country_code: string;
  is_default: boolean | number;
}

export interface CustomerAddressInput {
  address_label?: string;
  recipient_name?: string;
  mobile?: string;
  address_line_1: string;
  address_line_2?: string;
  city?: string;
  state?: string;
  postal_code?: string;
  country_code?: string;
  is_default?: boolean;
}

export interface CustomerAddressList {
  items: CustomerAddress[];
}

export interface CustomerAddressMutationResult {
  id: number;
}

@Injectable({ providedIn: 'root' })
export class CustomerAddressService {
  private readonly api = inject(ApiService);

  async list(tenantId: number): Promise<CustomerAddressList> {
    return this.request<CustomerAddressList>(
      '/api/v1/customers/addresses/list',
      'listMyAddresses',
      { tenant_id: this.requireTenantId(tenantId) },
      false,
    );
  }

  async create(tenantId: number, address: CustomerAddressInput): Promise<CustomerAddressMutationResult> {
    return this.request<CustomerAddressMutationResult>(
      '/api/v1/customers/addresses/create',
      'createMyAddress',
      { ...address, tenant_id: this.requireTenantId(tenantId) },
      true,
    );
  }

  async update(tenantId: number, addressId: number, address: CustomerAddressInput): Promise<CustomerAddressMutationResult> {
    return this.request<CustomerAddressMutationResult>(
      '/api/v1/customers/addresses/update',
      'updateMyAddress',
      { ...address, tenant_id: this.requireTenantId(tenantId), address_id: this.requireAddressId(addressId) },
      true,
    );
  }

  async delete(tenantId: number, addressId: number): Promise<unknown> {
    return this.request<unknown>(
      '/api/v1/customers/addresses/delete',
      'deleteMyAddress',
      { tenant_id: this.requireTenantId(tenantId), address_id: this.requireAddressId(addressId) },
      true,
    );
  }

  async setDefault(tenantId: number, addressId: number): Promise<CustomerAddressMutationResult> {
    return this.request<CustomerAddressMutationResult>(
      '/api/v1/customers/addresses/default',
      'setDefaultAddress',
      { tenant_id: this.requireTenantId(tenantId), address_id: this.requireAddressId(addressId) },
      true,
    );
  }

  private requireTenantId(value: number): number {
    if (!Number.isInteger(value) || value < 1) {
      throw new Error('A valid business context is required to manage addresses.');
    }
    return value;
  }

  private requireAddressId(value: number): number {
    if (!Number.isInteger(value) || value < 1) {
      throw new Error('A valid address ID is required.');
    }
    return value;
  }

  private async request<T>(
    path: string,
    actionType: string,
    actionData: Record<string, unknown>,
    manage: boolean,
  ): Promise<T> {
    const envelope = await firstValueFrom(this.api.post<T>(path, {
      customerParam: { actionType, actionData },
    }));
    if (envelope.status !== 'SUCCESS') {
      throw new ApiError(envelope.msgArr?.join(' ') || 'Customer address request failed.');
    }
    if (Array.isArray(envelope.data)) {
      throw new ApiError('The customer address response did not contain the expected data object.');
    }
    return envelope.data;
  }
}
