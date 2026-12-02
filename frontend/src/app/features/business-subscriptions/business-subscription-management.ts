import {
  ChangeDetectionStrategy,
  Component,
  HostListener,
  OnInit,
  computed,
  effect,
  inject,
  input,
  signal,
} from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { NotificationService } from '../../core/notifications';
import {
  ApplicationSubscription,
  BusinessRegistrationApiService,
  SubscriptionDetailRecord,
  SubscriptionPlan,
} from '../../core/business/business-registration-api.service';
import {
  GracePeriodInfo,
  getGracePeriodInfo,
  parseOfferedPlanFeatures,
} from '../../core/subscription/subscription-plan.utils';
import { BcnBadgeComponent } from '../../shared/components/bcn-badge/bcn-badge.component';
import { StatusBadgeComponent } from '../../shared/components/status-badge/status-badge.component';

export type SubscriptionDetail = SubscriptionDetailRecord;

export interface SubmittedCheckoutSummary {
  id: number;
  plan_name: string;
  amount: string | number;
  currency: string;
  billing_cycle: string;
  submitted_at: string;
  subscription_status: string;
}

@Component({
  selector: 'app-business-subscription-management',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, BcnBadgeComponent, StatusBadgeComponent],
  templateUrl: './business-subscription-management.html',
  styleUrl: './business-subscription-management.scss',
})
export class BusinessSubscriptionManagement implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly auth = inject(AuthService);
  private readonly api = inject(BusinessRegistrationApiService);
  private readonly notifications = inject(NotificationService);

  readonly tenantIdInput = input<number | null>(null);
  readonly embedded = input<boolean>(false);
  readonly canManage = input<boolean>(true);

  private readonly queryTenantId = Number(this.route.snapshot.queryParamMap.get('tenant_id') ?? 0);
  private lastLoadedTenantId = 0;

  readonly subscriptions = signal<ApplicationSubscription[]>([]);
  readonly plans = signal<SubscriptionPlan[]>([]);
  readonly payment = signal<ApplicationSubscription | null>(null);
  readonly step = signal<'overview' | 'payment' | 'submitted'>('overview');
  readonly paymentReference = signal('');
  readonly proofFile = signal<File | null>(null);
  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly error = signal('');
  readonly notice = signal('');

  // Staged Checkout Drawer state signals (Stage 1: 'select' -> Stage 2: 'review')
  readonly drawerOpen = signal(false);
  readonly drawerStep = signal<'select' | 'review'>('select');
  readonly selectedPlan = signal<SubscriptionPlan | null>(null);
  readonly drawerMode = signal<'renewal' | 'upgrade'>('renewal');
  readonly drawerReference = signal('');
  readonly drawerProofFile = signal<File | null>(null);
  readonly drawerProofPreviewUrl = signal<string | null>(null);
  readonly drawerBusy = signal(false);
  readonly drawerError = signal('');
  readonly cancellingPending = signal(false);
  readonly confirmingCancelId = signal<number | null>(null);
  readonly copiedUpi = signal(false);
  readonly lastSubmittedSummary = signal<SubmittedCheckoutSummary | null>(null);
  readonly paymentInstructions = signal<{
    payment_payee_name: string;
    payment_upi_id: string;
    payment_qr_url: string | null;
    payment_instructions: string | null;
  } | null>(null);

  // Subscription Details & Resubmission Drawer state signals
  readonly detailDrawerOpen = signal(false);
  readonly selectedDetail = signal<SubscriptionDetail | null>(null);
  readonly loadingDetail = signal(false);
  readonly detailError = signal('');
  readonly detailNotice = signal('');
  readonly resubmitReference = signal('');
  readonly resubmitPlanId = signal<number>(0);
  readonly resubmitProofFile = signal<File | null>(null);
  readonly resubmitProofPreviewUrl = signal<string | null>(null);
  readonly resubmitting = signal(false);

  readonly rejectedSubscriptions = computed<ApplicationSubscription[]>(() =>
    this.subscriptions().filter((item) => item.subscription_status === 'REJECTED'),
  );

  constructor() {
    effect(() => {
      const extTenantId = this.tenantIdInput();
      if (
        this.embedded() &&
        extTenantId !== null &&
        Number.isInteger(extTenantId) &&
        extTenantId > 0 &&
        extTenantId !== this.lastLoadedTenantId
      ) {
        this.lastLoadedTenantId = extTenantId;
        void this.load();
      }
    });
  }

  get tenantId(): number {
    const ext = this.tenantIdInput();
    return ext !== null && ext > 0 ? ext : this.queryTenantId;
  }

  @HostListener('document:keydown.escape')
  onEscapeKey(): void {
    if (this.drawerOpen() && !this.drawerBusy()) {
      this.closeDrawer();
    } else if (this.detailDrawerOpen() && !this.resubmitting()) {
      this.closeDetailDrawer();
    }
  }

  activeSubscription(): ApplicationSubscription | null {
    return (
      this.subscriptions().find(
        (item) =>
          item.subscription_status === 'ACTIVE' || item.subscription_status === 'GRACE_PERIOD',
      ) ?? null
    );
  }

  expiredSubscription(): ApplicationSubscription | null {
    return this.subscriptions().find((item) => item.subscription_status === 'EXPIRED') ?? null;
  }

  pendingSubscription(): ApplicationSubscription | null {
    return this.subscriptions().find((item) => item.subscription_status === 'PENDING') ?? null;
  }

  rejectedSubscription(): ApplicationSubscription | null {
    return this.rejectedSubscriptions()[0] ?? null;
  }

  graceInfo(subscription?: ApplicationSubscription | null): GracePeriodInfo {
    const target = subscription ?? this.activeSubscription();
    return getGracePeriodInfo(target?.subscription_status, target?.ends_on);
  }

  planFeatures(rawEntitlements: string | null | undefined): string[] {
    return parseOfferedPlanFeatures(rawEntitlements);
  }

  async ngOnInit(): Promise<void> {
    if (this.embedded()) {
      if (this.tenantId > 0 && this.lastLoadedTenantId !== this.tenantId) {
        this.lastLoadedTenantId = this.tenantId;
        await this.load();
      }
      return;
    }
    if (!Number.isInteger(this.tenantId) || this.tenantId < 1) {
      this.error.set('A valid business workspace is required.');
      return;
    }
    try {
      if (!(await this.auth.restoreSession())) {
        await this.router.navigate(['/login'], {
          queryParams: { returnUrl: '/business/subscriptions?tenant_id=' + this.tenantId },
        });
        return;
      }
      this.lastLoadedTenantId = this.tenantId;
      await this.load();
    } catch (error) {
      this.error.set(this.auth.errorMessage(error));
    }
  }

  async load(): Promise<void> {
    if (this.loading() || this.tenantId < 1) return;
    this.loading.set(true);
    this.error.set('');
    try {
      const [subscriptions, plans, pending] = await Promise.all([
        this.api.listOwnedSubscriptions(this.tenantId),
        this.api.getActivePlans(),
        this.api.getCurrentApplicationSubscription(null, this.tenantId).catch(() => null),
      ]);
      this.subscriptions.set(subscriptions);
      this.plans.set(plans);
      this.payment.set(pending);
      this.step.set('overview');
    } catch (error) {
      this.error.set(this.auth.errorMessage(error));
    } finally {
      this.loading.set(false);
    }
  }

  async loadPaymentInstructions(): Promise<void> {
    if (this.paymentInstructions()) return;
    try {
      const instructions = await this.api.getPaymentInstructions();
      this.paymentInstructions.set(instructions);
    } catch {
      this.paymentInstructions.set({
        payment_payee_name: 'Bavdhan Business Group',
        payment_upi_id: 'payments@bbg',
        payment_qr_url: null,
        payment_instructions:
          'Scan with any UPI application (Google Pay, PhonePe, Paytm, or BHIM) and upload your receipt.',
      });
    }
  }

  openRenewalDrawer(subscription: ApplicationSubscription): void {
    const matchingPlan =
      this.plans().find((p) => p.id === subscription.plan_id) ??
      ({
        id: subscription.plan_id,
        plan_code: subscription.plan_code || 'RENEWAL',
        plan_name: subscription.plan_name,
        price: String(subscription.amount),
        currency: subscription.currency,
        billing_cycle: subscription.billing_cycle,
        description: subscription.description || subscription.plan_description || '',
        entitlements: subscription.entitlements || subscription.plan_entitlements || '',
      } as SubscriptionPlan);

    this.selectedPlan.set(matchingPlan);
    this.drawerMode.set('renewal');
    this.drawerStep.set('select');
    this.drawerReference.set('');
    this.clearDrawerFile();
    this.drawerError.set('');
    this.drawerOpen.set(true);
    void this.loadPaymentInstructions();
  }

  openUpgradeDrawer(plan: SubscriptionPlan): void {
    const active = this.activeSubscription();
    this.selectedPlan.set(plan);
    this.drawerMode.set(active && plan.id === active.plan_id ? 'renewal' : 'upgrade');
    this.drawerStep.set('select');
    this.drawerReference.set('');
    this.clearDrawerFile();
    this.drawerError.set('');
    this.drawerOpen.set(true);
    void this.loadPaymentInstructions();
  }

  openUpgradeSelectionDrawer(): void {
    const active = this.activeSubscription();
    const allPlans = this.plans();
    const candidate =
      (active ? allPlans.find((p) => p.id !== active.plan_id) : null) ?? allPlans[0] ?? null;
    if (candidate) {
      this.openUpgradeDrawer(candidate);
    } else if (active) {
      this.openRenewalDrawer(active);
    }
  }

  explorePlans(): void {
    if (typeof document !== 'undefined') {
      const target = document.getElementById('available-plans-section');
      if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
      }
    }
    this.openUpgradeSelectionDrawer();
  }

  selectPlanInDrawer(plan: SubscriptionPlan): void {
    this.selectedPlan.set(plan);
    const active = this.activeSubscription();
    this.drawerMode.set(active && plan.id === active.plan_id ? 'renewal' : 'upgrade');
    this.drawerError.set('');
  }

  onPlanSelectChange(event: Event): void {
    const select = event.target as HTMLSelectElement;
    const planId = Number(select.value);
    const chosen = this.plans().find((p) => p.id === planId);
    if (chosen) {
      this.selectPlanInDrawer(chosen);
    }
  }

  proceedToCheckoutReview(): void {
    if (!this.selectedPlan()) {
      this.drawerError.set('Please select a subscription plan before continuing.');
      return;
    }
    if (this.pendingSubscription()) {
      this.drawerError.set(
        'A subscription request is already awaiting review. Cancel the pending request first if you want to submit another plan.',
      );
      return;
    }
    this.drawerError.set('');
    this.drawerStep.set('review');
    void this.loadPaymentInstructions();
  }

  backToPlanSelection(): void {
    if (this.drawerBusy()) return;
    this.drawerError.set('');
    this.drawerStep.set('select');
  }

  closeDrawer(): void {
    this.drawerOpen.set(false);
    this.drawerStep.set('select');
    this.selectedPlan.set(null);
    this.drawerError.set('');
    this.clearDrawerFile();
    this.drawerReference.set('');
  }

  onDrawerReferenceInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.drawerReference.set(input.value);
  }

  onDrawerProofSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    this.revokePreviewUrl(this.drawerProofPreviewUrl());
    this.drawerProofPreviewUrl.set(
      file && file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
    );
    this.drawerProofFile.set(file);
    input.value = '';
  }

  clearDrawerFile(): void {
    this.revokePreviewUrl(this.drawerProofPreviewUrl());
    this.drawerProofPreviewUrl.set(null);
    this.drawerProofFile.set(null);
  }

  private revokePreviewUrl(url: string | null): void {
    if (url && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
      URL.revokeObjectURL(url);
    }
  }

  async copyUpiId(upiId: string): Promise<void> {
    try {
      await navigator.clipboard.writeText(upiId);
      this.copiedUpi.set(true);
      setTimeout(() => this.copiedUpi.set(false), 2000);
    } catch {
      // Ignore clipboard write failure
    }
  }

  async submitDrawerPayment(): Promise<void> {
    const plan = this.selectedPlan();
    const file = this.drawerProofFile();
    if (!plan) {
      this.drawerError.set('Please select a subscription plan.');
      return;
    }
    const existingPending = this.pendingSubscription();
    if (existingPending) {
      this.drawerError.set(
        `A subscription request for ${existingPending.plan_name} is already awaiting review. Cancel that pending request first if you wish to submit another plan.`,
      );
      return;
    }
    if (!file) {
      this.drawerError.set('Please select and upload your payment receipt before submitting.');
      return;
    }
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    if (!allowedTypes.includes(file.type.toLowerCase())) {
      this.drawerError.set('Only JPG, PNG, WebP or PDF files are supported.');
      return;
    }
    if (file.size < 1 || file.size > 10 * 1024 * 1024) {
      this.drawerError.set('File size exceeds the 10MB limit.');
      return;
    }
    if (this.drawerBusy()) return;

    this.drawerBusy.set(true);
    this.drawerError.set('');
    try {
      const baseSubscription = this.activeSubscription() ?? this.expiredSubscription();
      let submittedSub: ApplicationSubscription;

      if (typeof this.api.submitStagedSubscriptionCheckout === 'function') {
        const result = await this.api.submitStagedSubscriptionCheckout(
          this.tenantId,
          plan.id,
          file,
          this.drawerReference(),
          baseSubscription?.id ?? null,
        );
        submittedSub = result.subscription;
      } else {
        let createdPending: ApplicationSubscription;
        if (baseSubscription && plan.id === baseSubscription.plan_id) {
          createdPending = await this.api.requestApplicationSubscriptionRenewal(
            this.tenantId,
            baseSubscription.id,
          );
        } else {
          createdPending = await this.api.requestApplicationSubscriptionUpgrade(
            this.tenantId,
            baseSubscription?.id ?? 0,
            plan.id,
          );
        }
        try {
          await this.api.uploadApplicationPaymentProof(
            null,
            this.tenantId,
            createdPending.id,
            file,
            this.drawerReference(),
          );
        } catch (uploadErr) {
          try {
            await this.api.cancelApplicationSubscription(this.tenantId, createdPending.id);
          } catch {
            await this.load();
          }
          throw uploadErr;
        }
        submittedSub = createdPending;
      }

      this.lastSubmittedSummary.set({
        id: submittedSub.id,
        plan_name: submittedSub.plan_name || plan.plan_name,
        amount: submittedSub.amount ?? plan.price,
        currency: submittedSub.currency || plan.currency,
        billing_cycle: submittedSub.billing_cycle || plan.billing_cycle,
        submitted_at: submittedSub.created_on || new Date().toISOString().slice(0, 19).replace('T', ' '),
        subscription_status: 'PENDING',
      });
      this.closeDrawer();
      const submitMsg = `Subscription request for ${plan.plan_name} and payment proof have been submitted for admin verification.`;
      this.notice.set(submitMsg);
      this.notifications.success(submitMsg);
      await this.load();
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.drawerError.set(msg);
      this.notifications.error(msg);
    } finally {
      this.drawerBusy.set(false);
    }
  }

  dismissSubmittedSummary(): void {
    this.lastSubmittedSummary.set(null);
  }

  promptCancelPendingRequest(subscriptionId: number): void {
    this.confirmingCancelId.set(subscriptionId);
  }

  abortCancelPendingRequest(): void {
    this.confirmingCancelId.set(null);
  }

  async cancelPendingRequest(subscriptionId: number): Promise<void> {
    if (this.cancellingPending()) return;
    this.cancellingPending.set(true);
    this.error.set('');
    this.notice.set('');
    try {
      await this.api.cancelApplicationSubscription(this.tenantId, subscriptionId);
      this.confirmingCancelId.set(null);
      if (this.lastSubmittedSummary()?.id === subscriptionId) {
        this.lastSubmittedSummary.set(null);
      }
      this.notice.set('Your pending subscription request has been cancelled.');
      this.notifications.success('Your pending subscription request has been cancelled.');
      await this.load();
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.error.set(msg);
      this.notifications.error(msg);
    } finally {
      this.cancellingPending.set(false);
    }
  }

  async openDetail(subscription: ApplicationSubscription): Promise<void> {
    this.selectedDetail.set(subscription);
    this.detailDrawerOpen.set(true);
    this.detailError.set('');
    this.detailNotice.set('');
    this.resubmitPlanId.set(subscription.plan_id);
    this.resubmitReference.set(subscription.latest_payment_reference ?? '');
    this.clearResubmitFile();
    this.loadingDetail.set(true);
    try {
      const fullDetail = await this.api.getSubscriptionDetail(this.tenantId, subscription.id);
      const merged: SubscriptionDetail = { ...subscription, ...fullDetail };
      this.selectedDetail.set(merged);
      const latestRef = merged.proofs?.[0]?.payment_reference ?? '';
      if (latestRef && !this.resubmitReference()) {
        this.resubmitReference.set(latestRef);
      }
    } catch {
      // Preserve summary record when detail call fails
    } finally {
      this.loadingDetail.set(false);
    }
  }

  closeDetailDrawer(): void {
    this.detailDrawerOpen.set(false);
    this.selectedDetail.set(null);
    this.clearResubmitFile();
    this.resubmitReference.set('');
    this.resubmitPlanId.set(0);
    this.detailError.set('');
    this.detailNotice.set('');
  }

  onResubmitPlanChange(event: Event): void {
    const select = event.target as HTMLSelectElement;
    this.resubmitPlanId.set(Number(select.value));
  }

  onResubmitReferenceInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.resubmitReference.set(input.value);
  }

  onResubmitFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    this.revokePreviewUrl(this.resubmitProofPreviewUrl());
    this.resubmitProofPreviewUrl.set(
      file && file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
    );
    this.resubmitProofFile.set(file);
    input.value = '';
  }

  clearResubmitFile(): void {
    this.revokePreviewUrl(this.resubmitProofPreviewUrl());
    this.resubmitProofPreviewUrl.set(null);
    this.resubmitProofFile.set(null);
  }

  selectedResubmitPlan(): SubscriptionPlan | null {
    const planId = this.resubmitPlanId();
    return this.plans().find((p) => p.id === planId) ?? null;
  }

  async submitResubmittedProof(): Promise<void> {
    const detail = this.selectedDetail();
    const file = this.resubmitProofFile();
    if (!detail || !file || this.resubmitting()) {
      this.detailError.set('Choose your revised payment receipt before submitting.');
      return;
    }
    const existingPending = this.pendingSubscription();
    if (existingPending && existingPending.id !== detail.id) {
      this.detailError.set(
        `Another subscription request (${existingPending.plan_name}) is already awaiting review. Cancel that pending request before resubmitting this one.`,
      );
      return;
    }
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    if (!allowedTypes.includes(file.type.toLowerCase())) {
      this.detailError.set('Only JPG, PNG, WebP or PDF files are supported.');
      return;
    }
    if (file.size < 1 || file.size > 10 * 1024 * 1024) {
      this.detailError.set('File size exceeds the 10MB limit.');
      return;
    }
    this.resubmitting.set(true);
    this.detailError.set('');
    this.detailNotice.set('');
    try {
      const targetPlanId = this.resubmitPlanId() || detail.plan_id;
      const changedPlanId = targetPlanId !== detail.plan_id ? targetPlanId : undefined;

      if (changedPlanId !== undefined) {
        await this.api.uploadApplicationPaymentProof(
          null,
          this.tenantId,
          detail.id,
          file,
          this.resubmitReference(),
          changedPlanId,
        );
      } else {
        await this.api.uploadApplicationPaymentProof(
          null,
          this.tenantId,
          detail.id,
          file,
          this.resubmitReference(),
        );
      }

      this.detailNotice.set(
        'Your revised payment proof has been resubmitted for Platform Admin review.',
      );
      this.notice.set(`Your ${detail.plan_name} subscription request has been resubmitted for review.`);
      this.notifications.success(`Your ${detail.plan_name} subscription request has been resubmitted for review.`);
      await this.load();
      try {
        const updated = await this.api.getSubscriptionDetail(this.tenantId, detail.id);
        this.selectedDetail.set({ ...detail, ...updated });
      } catch {
        // Keep updated list state
      }
      this.clearResubmitFile();
    } catch (error) {
      this.detailError.set(this.auth.errorMessage(error));
    } finally {
      this.resubmitting.set(false);
    }
  }

  onProofSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.proofFile.set(input.files?.[0] ?? null);
  }

  async submitProof(): Promise<void> {
    const payment = this.payment();
    const file = this.proofFile();
    if (!payment || !file || this.busy()) {
      this.error.set('Choose your payment receipt before submitting.');
      return;
    }
    this.busy.set(true);
    this.error.set('');
    try {
      await this.api.uploadApplicationPaymentProof(
        null,
        this.tenantId,
        payment.id,
        file,
        this.paymentReference(),
      );
      this.step.set('submitted');
      this.notice.set('Your payment proof has been submitted for admin review.');
      this.notifications.success('Your payment proof has been submitted for admin review.');
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.error.set(msg);
      this.notifications.error(msg);
    } finally {
      this.busy.set(false);
    }
  }

  async returnToOverview(): Promise<void> {
    await this.load();
  }
}
