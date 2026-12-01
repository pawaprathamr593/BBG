import { ChangeDetectionStrategy, Component, OnInit, inject, input, signal } from '@angular/core';
import {
  AdminPanQueueItem,
  BusinessPanStatusResponse,
  PanComplianceApiService,
} from '../../../../core/pan/pan-compliance-api.service';

@Component({
  selector: 'app-admin-pan-compliance',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <section class="admin-pan-panel glass-panel" aria-labelledby="admin-pan-heading">
      <div class="admin-pan-header">
        <div>
          <p class="eyebrow">COMPLIANCE &amp; TAX VERIFICATION</p>
          <h2 id="admin-pan-heading">Business PAN Queue &amp; Requirements</h2>
          <p class="admin-pan-subtitle">
            Manually verify submitted PAN records or assign PAN compliance requirements to existing
            approved businesses without suspending active operations.
          </p>
        </div>
        <button type="button" class="btn-pan-refresh" (click)="loadQueue()" [disabled]="loading()">
          {{ loading() ? 'Refreshing…' : 'Refresh Queue' }}
        </button>
      </div>

      @if (error()) {
        <div class="notice error" role="alert">{{ error() }}</div>
      }
      @if (notice()) {
        <div class="notice success" role="status">{{ notice() }}</div>
      }

      <div class="admin-pan-filters">
        <input
          type="search"
          [value]="search()"
          (input)="search.set($any($event.target).value)"
          (keyup.enter)="loadQueue()"
          placeholder="Search business name, tenant code, or masked PAN..."
          aria-label="Search PAN queue"
        />
        <select
          [value]="verificationFilter()"
          (change)="verificationFilter.set($any($event.target).value); loadQueue()"
          aria-label="Filter by PAN verification status"
        >
          <option value="ALL">All PAN Statuses</option>
          <option value="PENDING">Pending Verification</option>
          <option value="VERIFIED">Verified</option>
          <option value="REJECTED">Rejected</option>
        </select>
        <select
          [value]="requirementFilter()"
          (change)="requirementFilter.set($any($event.target).value); loadQueue()"
          aria-label="Filter by PAN requirement status"
        >
          <option value="ALL">All Requirement States</option>
          <option value="NOT_REVIEWED">Not Reviewed</option>
          <option value="REQUIRED">PAN Required</option>
          <option value="NOT_REQUIRED">Not Required</option>
        </select>
        <button type="button" class="btn-pan-search" (click)="loadQueue()">Filter</button>
      </div>

      @if (loading()) {
        <p class="admin-pan-loading" role="status">Loading PAN compliance queue…</p>
      } @else if (!items().length) {
        <p class="admin-pan-empty">No businesses match the selected PAN filters.</p>
      } @else {
        <div class="admin-pan-grid">
          <div class="admin-pan-list">
            @for (item of items(); track item.tenant_id) {
              <button
                type="button"
                class="admin-pan-row"
                [class.selected]="selectedItem()?.tenant_id === item.tenant_id"
                (click)="selectItem(item)"
              >
                <div class="row-top">
                  <strong>{{ item.business_name }}</strong>
                  <span class="pan-status-pill" [attr.data-status]="item.verification_status || item.requirement_status">
                    {{ item.verification_status || 'NO PAN' }}
                  </span>
                </div>
                <div class="row-meta">
                  <span>{{ item.tenant_code }}</span>
                  <span>·</span>
                  <span>{{ item.pan_masked || 'Not submitted' }}</span>
                  <span>·</span>
                  <span>Req: {{ item.requirement_status }}</span>
                </div>
              </button>
            }
          </div>

          @if (selectedItem(); as activeItem) {
            <div class="admin-pan-detail-card">
              <div class="detail-head">
                <div>
                  <h3>{{ activeItem.business_name }}</h3>
                  <p>{{ activeItem.tenant_code }} · Business #{{ activeItem.business_id }}</p>
                </div>
                @if (detailLoading()) {
                  <span class="detail-loading-tag">Loading…</span>
                }
              </div>

              @if (detail(); as panDetail) {
                @if (panDetail.current; as currentPan) {
                  <div class="pan-review-box">
                    <div class="pan-review-row">
                      <span><strong>Masked PAN:</strong> {{ currentPan.pan_masked }}</span>
                      <span><strong>Type:</strong> {{ currentPan.pan_owner_type }}</span>
                      @if (currentPan.pan_holder_name) {
                        <span><strong>Holder:</strong> {{ currentPan.pan_holder_name }}</span>
                      }
                      <span class="pan-status-pill" [attr.data-status]="currentPan.verification_status">
                        {{ currentPan.verification_status }}
                      </span>
                    </div>

                    @if (currentPan.pan_full) {
                      <div class="pan-full-reveal" role="status">
                        <strong>Verified Full PAN (Authorized View):</strong>
                        <code>{{ currentPan.pan_full }}</code>
                      </div>
                    } @else if (canApprove()) {
                      <button
                        type="button"
                        class="btn-pan-secondary"
                        (click)="revealFullPan(activeItem.tenant_id)"
                        [disabled]="busy()"
                      >
                        Reveal Full PAN for Verification
                      </button>
                    }

                    @if (currentPan.document_download_url) {
                      <a
                        class="btn-pan-doc-link"
                        [href]="currentPan.document_download_url"
                        target="_blank"
                        rel="noopener noreferrer"
                      >
                        View Private PAN Document ({{ currentPan.original_file_name || 'Document' }}) ↗
                      </a>
                    }

                    @if (currentPan.rejection_reason) {
                      <p class="pan-reject-note">
                        <strong>Rejection Reason:</strong> {{ currentPan.rejection_reason }}
                      </p>
                    }

                    @if (canApprove() && currentPan.verification_status === 'PENDING') {
                      <div class="pan-decision-controls">
                        <input
                          type="text"
                          [value]="rejectReason()"
                          (input)="rejectReason.set($any($event.target).value)"
                          placeholder="Mandatory reason if rejecting..."
                          aria-label="PAN rejection reason"
                        />
                        <div class="decision-btns">
                          <button
                            type="button"
                            class="btn-pan-verify"
                            (click)="verifyPan(currentPan.id)"
                            [disabled]="busy()"
                          >
                            Verify PAN
                          </button>
                          <button
                            type="button"
                            class="btn-pan-reject"
                            (click)="rejectPan(currentPan.id)"
                            [disabled]="busy()"
                          >
                            Reject PAN
                          </button>
                        </div>
                      </div>
                    }
                  </div>
                } @else {
                  <p class="admin-pan-empty">This business has not submitted PAN details yet.</p>
                }

                <!-- Existing Business Compliance Requirement Controls -->
                @if (canApprove()) {
                  <div class="pan-requirement-box">
                    <h4>Existing Business PAN Requirement</h4>
                    <div class="req-fields">
                      <select
                        [value]="reqStatus()"
                        (change)="reqStatus.set($any($event.target).value)"
                        aria-label="PAN requirement status"
                      >
                        <option value="REQUIRED">REQUIRED</option>
                        <option value="NOT_REQUIRED">NOT_REQUIRED</option>
                      </select>
                      @if (reqStatus() === 'REQUIRED') {
                        <input
                          type="date"
                          [value]="reqDueOn()"
                          (input)="reqDueOn.set($any($event.target).value)"
                          aria-label="PAN due date"
                        />
                      }
                      <input
                        type="text"
                        [value]="reqReason()"
                        (input)="reqReason.set($any($event.target).value)"
                        placeholder="Reason for compliance decision..."
                        aria-label="Compliance requirement reason"
                      />
                      <button
                        type="button"
                        class="btn-pan-save-req"
                        (click)="saveRequirement(activeItem.tenant_id)"
                        [disabled]="busy()"
                      >
                        Save Requirement
                      </button>
                    </div>
                  </div>
                }

                @if (panDetail.history.length > 1) {
                  <div class="pan-history-box">
                    <h4>Verification &amp; Resubmission History</h4>
                    <ul>
                      @for (hist of panDetail.history; track hist.id) {
                        <li>
                          <strong>{{ hist.pan_masked }}</strong> ({{ hist.pan_owner_type }}) —
                          <span>{{ hist.verification_status }}</span> · {{ hist.submitted_on }}
                          @if (hist.rejection_reason) {
                            <span> · Reason: {{ hist.rejection_reason }}</span>
                          }
                        </li>
                      }
                    </ul>
                  </div>
                }
              }
            </div>
          }
        </div>
      }
    </section>
  `,
  styles: `
    .admin-pan-panel {
      margin-bottom: 24px;
      padding: 20px 24px;
      border-radius: var(--bbg-radius-xl, 16px);
      background: var(--bbg-surface-card);
      border: 1px solid var(--bbg-border-default);
    }
    .admin-pan-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 16px;
      flex-wrap: wrap;
      margin-bottom: 16px;
    }
    .admin-pan-header h2 {
      margin: 4px 0;
      font-size: 1.2rem;
      font-weight: 800;
    }
    .admin-pan-subtitle {
      margin: 0;
      color: var(--bbg-text-secondary);
      font-size: 0.85rem;
    }
    .admin-pan-filters {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-bottom: 16px;
    }
    .admin-pan-filters input,
    .admin-pan-filters select {
      min-height: 38px;
      padding: 0 12px;
      border-radius: 10px;
      border: 1px solid var(--bbg-border-default);
      background: var(--bbg-surface-input, var(--bbg-surface-card));
      color: var(--bbg-text-primary);
      font: inherit;
      font-size: 0.84rem;
    }
    .admin-pan-filters input {
      flex: 1 1 220px;
    }
    .admin-pan-grid {
      display: grid;
      grid-template-columns: minmax(260px, 0.9fr) 1.3fr;
      gap: 16px;
    }
    @media (max-width: 900px) {
      .admin-pan-grid {
        grid-template-columns: 1fr;
      }
    }
    .admin-pan-list {
      display: grid;
      gap: 8px;
      align-content: start;
      max-height: 460px;
      overflow-y: auto;
    }
    .admin-pan-row {
      display: grid;
      gap: 6px;
      padding: 12px 14px;
      border-radius: 12px;
      border: 1px solid var(--bbg-border-default);
      background: var(--bbg-surface-subtle, transparent);
      color: var(--bbg-text-primary);
      text-align: left;
      cursor: pointer;
      font: inherit;
    }
    .admin-pan-row.selected {
      border-color: var(--bbg-brand-primary, #174d35);
      background: var(--bbg-brand-primary-soft, rgba(23, 77, 53, 0.08));
    }
    .row-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
    }
    .row-meta {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      font-size: 0.78rem;
      color: var(--bbg-text-secondary);
    }
    .admin-pan-detail-card {
      padding: 16px;
      border-radius: 14px;
      border: 1px solid var(--bbg-border-default);
      background: var(--bbg-surface-subtle, transparent);
      display: grid;
      gap: 14px;
      align-content: start;
    }
    .pan-review-box,
    .pan-requirement-box,
    .pan-history-box {
      display: grid;
      gap: 10px;
      padding: 12px;
      border-radius: 10px;
      background: var(--bbg-surface-card);
      border: 1px solid var(--bbg-border-default);
    }
    .pan-review-row {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: center;
      font-size: 0.85rem;
    }
    .pan-decision-controls,
    .req-fields {
      display: grid;
      gap: 8px;
    }
    .pan-decision-controls input,
    .req-fields input,
    .req-fields select {
      min-height: 36px;
      padding: 0 10px;
      border-radius: 8px;
      border: 1px solid var(--bbg-border-default);
      background: var(--bbg-surface-input, var(--bbg-surface-card));
      color: var(--bbg-text-primary);
      font: inherit;
      font-size: 0.84rem;
    }
    .decision-btns {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
    .btn-pan-refresh,
    .btn-pan-search,
    .btn-pan-secondary,
    .btn-pan-verify,
    .btn-pan-reject,
    .btn-pan-save-req {
      min-height: 36px;
      padding: 0 14px;
      border-radius: 9px;
      border: 1px solid var(--bbg-border-default);
      font: inherit;
      font-size: 0.82rem;
      font-weight: 700;
      cursor: pointer;
    }
    .btn-pan-verify,
    .btn-pan-save-req,
    .btn-pan-search {
      background: var(--bbg-brand-primary, #174d35);
      border-color: var(--bbg-brand-primary, #174d35);
      color: #ffffff;
    }
    .btn-pan-reject {
      background: #dc2626;
      border-color: #dc2626;
      color: #ffffff;
    }
    .btn-pan-doc-link {
      color: var(--bbg-brand-primary, #174d35);
      font-size: 0.84rem;
      font-weight: 700;
      text-decoration: underline;
    }
  `,
})
export class AdminPanComplianceComponent implements OnInit {
  private readonly panApi = inject(PanComplianceApiService);

  readonly canApprove = input(false);
  readonly items = signal<AdminPanQueueItem[]>([]);
  readonly selectedItem = signal<AdminPanQueueItem | null>(null);
  readonly detail = signal<BusinessPanStatusResponse | null>(null);
  readonly loading = signal(false);
  readonly detailLoading = signal(false);
  readonly busy = signal(false);
  readonly error = signal('');
  readonly notice = signal('');
  readonly search = signal('');
  readonly verificationFilter = signal('ALL');
  readonly requirementFilter = signal('ALL');
  readonly rejectReason = signal('');
  readonly reqStatus = signal<'REQUIRED' | 'NOT_REQUIRED'>('REQUIRED');
  readonly reqDueOn = signal('');
  readonly reqReason = signal('');

  ngOnInit(): void {
    void this.loadQueue();
  }

  async loadQueue(): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try {
      const res = await this.panApi.listAdminPanQueue({
        verification_status: this.verificationFilter(),
        requirement_status: this.requirementFilter(),
        search: this.search().trim(),
      });
      this.items.set(res.items);
      const currentSelected = this.selectedItem();
      if (currentSelected) {
        const refreshed = res.items.find((i) => i.tenant_id === currentSelected.tenant_id) ?? null;
        if (refreshed) {
          await this.selectItem(refreshed);
        }
      }
    } catch (err) {
      this.error.set(err instanceof Error ? err.message : 'Unable to load PAN queue.');
    } finally {
      this.loading.set(false);
    }
  }

  async selectItem(item: AdminPanQueueItem): Promise<void> {
    this.selectedItem.set(item);
    this.detailLoading.set(true);
    this.rejectReason.set('');
    this.error.set('');
    try {
      const data = await this.panApi.getAdminPanDetail(item.tenant_id, false);
      this.detail.set(data);
      this.reqStatus.set(
        data.requirement.requirement_status === 'NOT_REQUIRED' ? 'NOT_REQUIRED' : 'REQUIRED',
      );
      this.reqDueOn.set(data.requirement.due_on ?? '');
      this.reqReason.set(data.requirement.reason ?? '');
    } catch (err) {
      this.error.set(err instanceof Error ? err.message : 'Unable to load PAN details.');
    } finally {
      this.detailLoading.set(false);
    }
  }

  async revealFullPan(tenantId: number): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    try {
      const data = await this.panApi.getAdminPanDetail(tenantId, true);
      this.detail.set(data);
    } catch (err) {
      this.error.set(err instanceof Error ? err.message : 'Unable to reveal PAN.');
    } finally {
      this.busy.set(false);
    }
  }

  async verifyPan(panId: number): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try {
      await this.panApi.verifyBusinessPan(panId);
      this.notice.set('PAN verified successfully.');
      await this.loadQueue();
    } catch (err) {
      this.error.set(err instanceof Error ? err.message : 'Unable to verify PAN.');
    } finally {
      this.busy.set(false);
    }
  }

  async rejectPan(panId: number): Promise<void> {
    const reason = this.rejectReason().trim();
    if (!reason) {
      this.error.set('Please enter a rejection reason before rejecting PAN.');
      return;
    }
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try {
      await this.panApi.rejectBusinessPan(panId, reason);
      this.notice.set('PAN rejected and feedback recorded.');
      this.rejectReason.set('');
      await this.loadQueue();
    } catch (err) {
      this.error.set(err instanceof Error ? err.message : 'Unable to reject PAN.');
    } finally {
      this.busy.set(false);
    }
  }

  async saveRequirement(tenantId: number): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try {
      await this.panApi.setBusinessPanRequirement({
        tenant_id: tenantId,
        requirement_status: this.reqStatus(),
        due_on: this.reqStatus() === 'REQUIRED' ? this.reqDueOn() : undefined,
        reason: this.reqReason().trim() || undefined,
      });
      this.notice.set('PAN compliance requirement saved.');
      await this.loadQueue();
    } catch (err) {
      this.error.set(err instanceof Error ? err.message : 'Unable to save PAN requirement.');
    } finally {
      this.busy.set(false);
    }
  }
}
