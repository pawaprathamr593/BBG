import { Injectable, computed, effect, inject, signal, untracked } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AuthService } from '../../core/auth/auth.service';
import {
  DashboardApiService,
  DashboardPermission,
} from '../../core/dashboard/dashboard-api.service';
import {
  MarketplaceApiService,
  MarketplaceBusinessDetail,
} from '../../core/marketplace/marketplace-api.service';
import { hasWorkspacePermission } from '../../core/workspace/workspace-access';

@Injectable()
export class StorefrontContextService {
  private readonly api = inject(MarketplaceApiService);
  private readonly dashboardApi = inject(DashboardApiService);
  private readonly auth = inject(AuthService);

  readonly detail = signal<MarketplaceBusinessDetail | null>(null);
  readonly loading = signal(true);
  readonly error = signal('');

  readonly tenantId = computed<number | null>(() => {
    const raw = this.detail()?.business?.tenant_id;
    return typeof raw === 'number' && raw > 0 ? raw : null;
  });

  readonly tenantPermissions = signal<DashboardPermission[]>([]);
  readonly permissionsLoading = signal(false);

  readonly canEditProducts = computed(
    () =>
      this.auth.isAuthenticated() &&
      this.tenantId() !== null &&
      hasWorkspacePermission(this.tenantPermissions(), 'TENANT', 'catalogue.update'),
  );

  readonly canEditPromotions = computed(
    () =>
      this.auth.isAuthenticated() &&
      this.tenantId() !== null &&
      hasWorkspacePermission(this.tenantPermissions(), 'TENANT', 'promotion.update'),
  );

  readonly canEditStorefront = computed(
    () =>
      this.auth.isAuthenticated() &&
      this.tenantId() !== null &&
      hasWorkspacePermission(this.tenantPermissions(), 'TENANT', 'business.update'),
  );

  private permissionRequestId = 0;

  constructor() {
    effect(() => {
      const authenticated = this.auth.isAuthenticated();
      const tenantId = this.tenantId();
      untracked(() => {
        if (!authenticated || tenantId === null) {
          this.permissionRequestId += 1;
          this.tenantPermissions.set([]);
          this.permissionsLoading.set(false);
          return;
        }
        void this.loadTenantPermissions(tenantId);
      });
    });
  }

  async load(slug: string): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    this.detail.set(null);
    this.tenantPermissions.set([]);
    try {
      const response = await firstValueFrom(this.api.getBusiness(slug));
      if (response.status !== 'SUCCESS' || !response.data || Array.isArray(response.data))
        throw new Error(response.msgArr?.[0] || 'This storefront is not available.');
      this.detail.set(response.data as MarketplaceBusinessDetail);
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to load this storefront.');
    } finally {
      this.loading.set(false);
    }
  }

  /**
   * Re-fetch storefront business/settings in place without blanking the UI.
   */
  async refresh(): Promise<void> {
    const slug = this.detail()?.business?.business_slug;
    if (!slug) return;
    try {
      const response = await firstValueFrom(this.api.getBusiness(slug));
      if (response.status === 'SUCCESS' && response.data && !Array.isArray(response.data)) {
        this.detail.set(response.data as MarketplaceBusinessDetail);
      }
    } catch {
      // Keep currently displayed detail on transient refresh failure.
    }
  }

  private async loadTenantPermissions(tenantId: number): Promise<void> {
    const requestId = ++this.permissionRequestId;
    this.permissionsLoading.set(true);
    try {
      const permissions = await this.dashboardApi.getPermissions(tenantId);
      if (requestId !== this.permissionRequestId) return;
      this.tenantPermissions.set(Array.isArray(permissions) ? permissions : []);
    } catch {
      if (requestId === this.permissionRequestId) {
        this.tenantPermissions.set([]);
      }
    } finally {
      if (requestId === this.permissionRequestId) {
        this.permissionsLoading.set(false);
      }
    }
  }
}
