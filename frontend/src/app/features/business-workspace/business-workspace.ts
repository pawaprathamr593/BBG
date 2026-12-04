import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  computed,
  inject,
  signal,
} from '@angular/core';
import { Router } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { NotificationService } from '../../core/notifications/notification.service';
import {
  BusinessApplication,
  BusinessRegistrationApiService,
} from '../../core/business/business-registration-api.service';
import { WorkspaceContextService } from '../../core/workspace/workspace-context.service';
import {
  BusinessPanStatusResponse,
  PanComplianceApiService,
  PanOwnerType,
} from '../../core/pan/pan-compliance-api.service';
import { GracePeriodInfo, getGracePeriodInfo } from '../../core/subscription/subscription-plan.utils';
import { StatusBadgeComponent } from '../../shared/components/status-badge/status-badge.component';
import { PaginationComponent } from '../../shared/components/pagination/pagination.component';

@Component({
  changeDetection: ChangeDetectionStrategy.OnPush,
  selector: 'app-business-workspace',
  standalone: true,
  imports: [StatusBadgeComponent, PaginationComponent],
  templateUrl: './business-workspace.html',
  styleUrl: './business-workspace.scss',
})
export class BusinessWorkspace implements OnInit {
  private readonly auth = inject(AuthService);
  private readonly api = inject(BusinessRegistrationApiService);
  private readonly panApi = inject(PanComplianceApiService);
  private readonly workspace = inject(WorkspaceContextService);
  private readonly router = inject(Router);
  private readonly notifications = inject(NotificationService);

  readonly loading = signal(true);
  readonly error = signal('');
  readonly applications = signal<BusinessApplication[]>([]);
  readonly currentPage = signal(1);
  readonly pageSize = 3;
  readonly visibleApplications = computed(() => {
    const all = this.applications();
    const totalPages = Math.max(1, Math.ceil(all.length / this.pageSize));
    const safePage = Math.min(this.currentPage(), totalPages);
    const start = (safePage - 1) * this.pageSize;
    return all.slice(start, start + this.pageSize);
  });
  readonly rejectedPaymentBusinessIds = signal<number[]>([]);
  readonly rejectedPaymentReasons = signal<Record<number, string>>({});
  readonly gracePeriodsByTenantId = signal<Record<number, GracePeriodInfo>>({});
  readonly panStatusByTenantId = signal<Record<number, BusinessPanStatusResponse>>({});
  readonly panModalTenantId = signal<number | null>(null);
  readonly panOwnerType = signal<PanOwnerType>('BUSINESS');
  readonly panNumber = signal('');
  readonly panHolderName = signal('');
  readonly panDocumentFile = signal<File | null>(null);
  readonly panModalError = signal('');
  readonly panModalBusy = signal(false);
  readonly actionBusy = signal<string | null>(null);
  readonly actionError = signal<string>('');

  panStatusFor(tenantId: number): BusinessPanStatusResponse | null {
    return this.panStatusByTenantId()[tenantId] ?? null;
  }

  openPanModal(tenantId: number): void {
    const existing = this.panStatusFor(tenantId)?.current;
    this.panModalTenantId.set(tenantId);
    this.panOwnerType.set(existing?.pan_owner_type ?? 'BUSINESS');
    this.panNumber.set('');
    this.panHolderName.set(existing?.pan_holder_name ?? '');
    this.panDocumentFile.set(null);
    this.panModalError.set('');
  }

  closePanModal(): void {
    this.panModalTenantId.set(null);
    this.panModalError.set('');
    this.panDocumentFile.set(null);
  }

  onPanOwnerTypeChange(type: PanOwnerType): void {
    this.panOwnerType.set(type);
    if (type === 'BUSINESS') {
      this.panHolderName.set('');
    }
  }

  onPanNumberInput(value: string): void {
    this.panNumber.set(value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 10));
  }

  onPanFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.panDocumentFile.set(input.files?.[0] ?? null);
    this.panModalError.set('');
  }

  async submitPanUpdate(): Promise<void> {
    const tenantId = this.panModalTenantId();
    if (!tenantId || this.panModalBusy()) return;

    const pan = this.panNumber().trim().toUpperCase();
    if (!/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(pan)) {
      this.panModalError.set('Enter a valid 10-character PAN (e.g. ABCDE1234F).');
      return;
    }
    if (this.panOwnerType() === 'INDIVIDUAL' && !this.panHolderName().trim()) {
      this.panModalError.set('Enter the individual PAN holder name.');
      return;
    }
    const file = this.panDocumentFile();
    if (!file) {
      this.panModalError.set('Upload the PAN card document (JPG, PNG, WEBP, or PDF).');
      return;
    }

    this.panModalBusy.set(true);
    this.panModalError.set('');
    try {
      const uploaded = await this.panApi.uploadPanDocument(tenantId, file);
      await this.panApi.saveBusinessPan({
        tenant_id: tenantId,
        pan_owner_type: this.panOwnerType(),
        pan_number: pan,
        pan_holder_name:
          this.panOwnerType() === 'INDIVIDUAL' ? this.panHolderName().trim() : undefined,
        s3_object_key: uploaded.object_key,
        original_file_name: uploaded.original_file_name,
        mime_type: uploaded.mime_type,
        file_size: uploaded.file_size,
      });
      const updated = await this.panApi.getMyBusinessPan(tenantId);
      this.panStatusByTenantId.update((prev) => ({ ...prev, [tenantId]: updated }));
      this.closePanModal();
    } catch (error) {
      this.panModalError.set(this.auth.errorMessage(error));
    } finally {
      this.panModalBusy.set(false);
    }
  }

  gracePeriodFor(tenantId: number): GracePeriodInfo | null {
    return this.gracePeriodsByTenantId()[tenantId] ?? null;
  }

  dismissActionError(): void {
    this.actionError.set('');
  }

  initials(name?: string): string {
    const target = name?.trim() || 'BB';
    return (
      target
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => p.charAt(0).toUpperCase())
        .join('') || 'BB'
    );
  }

  onPageChange(page: number): void {
    this.currentPage.set(page);
  }

  ngOnInit(): void {
    void this.load();
  }

  async load(): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try {
      if (!(await this.auth.restoreSession())) {
        await this.router.navigate(['/']);
        return;
      }
      if (!this.auth.user()) await this.auth.loadProfile();
      const applications = await this.api.getMyApplications();
      if (!applications.length) {
        await this.router.navigate(['/dashboard/businesses/register']);
        return;
      }
      this.applications.set(applications);
      const rejectedPaymentStates = await Promise.all(
        applications
          .filter((business) => business.approval_status === 'PENDING')
          .map(async (business) => {
            try {
              const subscription = await this.api.getCurrentApplicationSubscription(
                business.business_id,
                business.tenant_id,
              );
              return subscription?.subscription_status === 'REJECTED'
                ? { businessId: business.business_id, reason: subscription.rejection_reason ?? '' }
                : null;
            } catch {
              return null;
            }
          }),
      );
      const rejectedPayments = rejectedPaymentStates.filter(
        (item): item is { businessId: number; reason: string } => item !== null,
      );
      this.rejectedPaymentBusinessIds.set(rejectedPayments.map((item) => item.businessId));
      this.rejectedPaymentReasons.set(
        Object.fromEntries(rejectedPayments.map((item) => [item.businessId, item.reason])),
      );

      const graceStates = await Promise.all(
        applications
          .filter((business) => business.approval_status === 'APPROVED' && business.tenant_id > 0)
          .map(async (business) => {
            try {
              const subscription = await this.api.getCurrentApplicationSubscription(
                null,
                business.tenant_id,
              );
              if (subscription) {
                const info = getGracePeriodInfo(
                  subscription.subscription_status,
                  subscription.ends_on,
                );
                if (info.inGracePeriod) {
                  return { tenantId: business.tenant_id, info };
                }
              }
              return null;
            } catch {
              return null;
            }
          }),
      );
      const activeGrace = graceStates.filter(
        (item): item is { tenantId: number; info: GracePeriodInfo } => item !== null,
      );
      this.gracePeriodsByTenantId.set(
        Object.fromEntries(activeGrace.map((item) => [item.tenantId, item.info])),
      );
      const panEntries = await Promise.all(
        applications.map(async (business) => {
          try {
            const pan = await this.panApi.getMyBusinessPan(business.tenant_id);
            return [business.tenant_id, pan] as const;
          } catch {
            return null;
          }
        }),
      );
      this.panStatusByTenantId.set(
        Object.fromEntries(
          panEntries.filter(
            (entry): entry is readonly [number, BusinessPanStatusResponse] => entry !== null,
          ),
        ),
      );
    } catch (error) {
      this.error.set(this.auth.errorMessage(error));
    } finally {
      this.loading.set(false);
    }
  }

  locationLabel(business: BusinessApplication): string {
    return (
      [business.city, business.state].filter((part): part is string => !!part).join(', ') ||
      'Not provided'
    );
  }

  statusLabel(status: string): string {
    return status === 'APPROVED'
      ? 'Approved'
      : status === 'REJECTED'
        ? 'Needs attention'
        : status === 'DRAFT'
          ? 'Draft'
          : 'Pending review';
  }

  resumeDraft(business: BusinessApplication): void {
    if (business.approval_status !== 'DRAFT') return;
    void this.router.navigate(['/dashboard/businesses/register'], {
      queryParams: { business_id: business.business_id, tenant_id: business.tenant_id },
    });
  }

  registerAnotherBusiness(): void {
    void this.router.navigate(['/dashboard/businesses/register']);
  }

  resumePayment(business: BusinessApplication): void {
    if (!this.rejectedPaymentBusinessIds().includes(business.business_id)) return;
    void this.router.navigate(['/dashboard/businesses/register'], {
      queryParams: { business_id: business.business_id, tenant_id: business.tenant_id },
    });
  }

  async manageSubscription(business: BusinessApplication): Promise<void> {
    if (business.approval_status !== 'APPROVED' || this.actionBusy()) return;
    this.actionError.set('');
    this.actionBusy.set(business.business_id + '-subscription');
    try {
      await this.workspace.switchWorkspace(Number(business.tenant_id));
      await this.router.navigate(['/dashboard/subscriptions']);
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.actionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.actionBusy.set(null);
    }
  }

  async manageStorefront(business: BusinessApplication): Promise<void> {
    if (business.approval_status !== 'APPROVED' || this.actionBusy()) return;
    this.actionError.set('');
    this.actionBusy.set(business.business_id + '-storefront');
    try {
      await this.workspace.switchWorkspace(Number(business.tenant_id));
      await this.router.navigate(['/dashboard/storefront']);
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.actionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.actionBusy.set(null);
    }
  }

  async manageTeam(business: BusinessApplication): Promise<void> {
    if (business.approval_status !== 'APPROVED' || this.actionBusy()) return;
    this.actionError.set('');
    this.actionBusy.set(business.business_id + '-team');
    try {
      await this.workspace.switchWorkspace(Number(business.tenant_id));
      await this.router.navigate(['/dashboard/members']);
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.actionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.actionBusy.set(null);
    }
  }

  async manageCatalogue(business: BusinessApplication): Promise<void> {
    if (business.approval_status !== 'APPROVED' || this.actionBusy()) return;
    this.actionError.set('');
    this.actionBusy.set(business.business_id + '-catalogue');
    try {
      await this.workspace.switchWorkspace(Number(business.tenant_id));
      await this.router.navigate(['/dashboard/catalogue']);
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.actionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.actionBusy.set(null);
    }
  }

  async manageOrders(business: BusinessApplication): Promise<void> {
    if (business.approval_status !== 'APPROVED' || this.actionBusy()) return;
    this.actionError.set('');
    this.actionBusy.set(business.business_id + '-orders');
    try {
      await this.workspace.switchWorkspace(Number(business.tenant_id));
      await this.router.navigate(['/dashboard/orders']);
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.actionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.actionBusy.set(null);
    }
  }

  async manageProfile(business: BusinessApplication): Promise<void> {
    if (business.approval_status !== 'APPROVED' || this.actionBusy()) return;
    this.actionError.set('');
    this.actionBusy.set(business.business_id + '-profile');
    try {
      await this.workspace.switchWorkspace(Number(business.tenant_id));
      await this.router.navigate(['/dashboard/profile']);
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.actionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.actionBusy.set(null);
    }
  }

  async openWorkspace(business: BusinessApplication): Promise<void> {
    if (business.approval_status !== 'APPROVED' || this.actionBusy()) return;
    this.actionError.set('');
    this.actionBusy.set(business.business_id + '-open');
    try {
      await this.workspace.switchWorkspace(Number(business.tenant_id));
      await this.router.navigate(['/dashboard']);
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.actionError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.actionBusy.set(null);
    }
  }

  visitMarketplace(): void {
    void this.router.navigate(['/']);
  }
}
