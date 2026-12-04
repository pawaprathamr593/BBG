import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { BlacklistApiService } from '../../../core/blacklist/blacklist-api.service';
import { BlacklistEntry, BlacklistMatchMode } from '../../../core/blacklist/blacklist.models';
import { ConfirmationService } from '../../../core/notifications/confirmation.service';
import { NotificationService } from '../../../core/notifications/notification.service';
import { SkeletonLoaderComponent } from '../../../shared/components/skeleton-loader/skeleton-loader.component';
import { WorkspaceDrawer } from '../../../shared/workspace-drawer/workspace-drawer';
import {
  WorkspaceRecordCardModel,
  WorkspaceRecordsModule,
} from '../../dashboard/components/workspace-records-module/workspace-records-module';

@Component({
  selector: 'app-blacklist-admin-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [FormsModule, WorkspaceDrawer, SkeletonLoaderComponent, WorkspaceRecordsModule],
  templateUrl: './blacklist-admin-page.component.html',
  styleUrl: './blacklist-admin-page.component.scss',
})
export class BlacklistAdminPageComponent implements OnInit {
  private readonly api = inject(BlacklistApiService);
  private readonly toast = inject(NotificationService);
  private readonly confirm = inject(ConfirmationService);

  protected readonly items = signal<BlacklistEntry[]>([]);
  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly page = signal(1);
  protected readonly pageSize = signal(20);
  protected readonly total = signal(0);

  protected readonly search = signal('');
  protected readonly matchModeFilter = signal('');
  protected readonly activeFilter = signal<string>('');

  protected readonly editorOpen = signal(false);
  protected readonly editingId = signal<number | null>(null);
  protected readonly formTerm = signal('');
  protected readonly formMode = signal<BlacklistMatchMode>('EXACT_WORD');
  protected readonly formActive = signal(true);
  protected readonly formNotes = signal('');
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);

  protected readonly totalPages = computed(() =>
    Math.max(1, Math.ceil(this.total() / this.pageSize())),
  );

  protected readonly recordCardModels = computed<WorkspaceRecordCardModel[]>(() =>
    this.items().map((item) => ({
      id: item.id,
      record: item as unknown as Record<string, unknown>,
      title: item.term,
      subtitle: item.notes || `Normalized: ${item.normalized_term}`,
      status: item.is_active ? 'ACTIVE' : 'INACTIVE',
      statusClass: '',
      fields: [
        { key: 'match_mode', label: 'Match Mode', value: item.match_mode },
        { key: 'normalized_term', label: 'Normalized', value: item.normalized_term },
        {
          key: 'updated_on',
          label: 'Updated',
          value: item.updated_by_name
            ? `${item.updated_on} by ${item.updated_by_name}`
            : item.updated_on,
        },
      ],
      bcn: null,
      showBcn: false,
      showDetail: false,
      showSubscriptionReview: false,
      paymentQr: null,
      media: [],
      showProofUpload: false,
      proofFileName: null,
      actions: [
        { key: 'edit', label: 'Edit' },
        { key: 'toggle', label: item.is_active ? 'Deactivate' : 'Activate' },
        { key: 'delete', label: 'Delete', danger: true },
      ],
    })),
  );

  ngOnInit(): void {
    void this.load();
  }

  protected applyFilters(): void {
    this.page.set(1);
    void this.load();
  }

  protected resetFilters(): void {
    this.search.set('');
    this.matchModeFilter.set('');
    this.activeFilter.set('');
    this.page.set(1);
    void this.load();
  }

  protected handleRecordAction(event: {
    action: string;
    record: Record<string, unknown>;
  }): void {
    const entry = event.record as unknown as BlacklistEntry;
    if (event.action === 'edit') {
      this.openEdit(entry);
    } else if (event.action === 'toggle') {
      void this.toggleActive(entry);
    } else if (event.action === 'delete') {
      void this.deleteEntry(entry);
    }
  }

  protected openCreate(): void {
    this.editingId.set(null);
    this.formTerm.set('');
    this.formMode.set('EXACT_WORD');
    this.formActive.set(true);
    this.formNotes.set('');
    this.formError.set(null);
    this.editorOpen.set(true);
  }

  protected openEdit(entry: BlacklistEntry): void {
    this.editingId.set(entry.id);
    this.formTerm.set(entry.term);
    this.formMode.set(entry.match_mode);
    this.formActive.set(Boolean(Number(entry.is_active)));
    this.formNotes.set(entry.notes ?? '');
    this.formError.set(null);
    this.editorOpen.set(true);
  }

  protected closeEditor(): void {
    if (this.saving()) return;
    this.editorOpen.set(false);
  }

  protected async saveEntry(): Promise<void> {
    if (this.saving()) return;
    const term = this.formTerm().trim();
    if (term.length < 2) {
      this.formError.set('Restricted term must be at least 2 characters.');
      return;
    }

    this.saving.set(true);
    this.formError.set(null);
    try {
      const id = this.editingId();
      if (id) {
        await this.api.updateEntry({
          id,
          term,
          match_mode: this.formMode(),
          is_active: this.formActive() ? 1 : 0,
          notes: this.formNotes().trim() || null,
        });
        this.toast.success('Blacklist entry updated.', 'Blacklist');
      } else {
        await this.api.createEntry({
          term,
          match_mode: this.formMode(),
          is_active: this.formActive() ? 1 : 0,
          notes: this.formNotes().trim() || null,
        });
        this.toast.success('Restricted term added to blacklist.', 'Blacklist');
      }
      this.editorOpen.set(false);
      await this.load();
    } catch (error) {
      this.formError.set(error instanceof Error ? error.message : 'Unable to save blacklist entry.');
    } finally {
      this.saving.set(false);
    }
  }

  protected async toggleActive(entry: BlacklistEntry): Promise<void> {
    const nextActive = !Number(entry.is_active);
    try {
      await this.api.toggleEntry(entry.id, nextActive);
      this.toast.success(
        nextActive ? 'Blacklist rule activated.' : 'Blacklist rule deactivated.',
        'Blacklist',
      );
      await this.load();
    } catch (error) {
      this.toast.error(error instanceof Error ? error.message : 'Unable to update entry.');
    }
  }

  protected async deleteEntry(entry: BlacklistEntry): Promise<void> {
    const result = await this.confirm.confirm({
      type: 'destructive',
      title: 'Delete Restricted Term',
      message: `Soft-delete "${entry.term}" from the global blacklist?`,
      confirmText: 'Delete',
      cancelText: 'Cancel',
    });
    if (!result.confirmed) return;

    try {
      await this.api.deleteEntry(entry.id);
      this.toast.success('Blacklist entry deleted.', 'Blacklist');
      await this.load();
    } catch (error) {
      this.toast.error(error instanceof Error ? error.message : 'Unable to delete entry.');
    }
  }

  protected goToPage(next: number): void {
    if (next < 1 || next > this.totalPages() || next === this.page()) return;
    this.page.set(next);
    void this.load();
  }

  protected onPageSizeChange(nextSize: number): void {
    if (nextSize === this.pageSize()) return;
    this.pageSize.set(nextSize);
    this.page.set(1);
    void this.load();
  }

  protected async load(): Promise<void> {
    this.loading.set(true);
    this.error.set(null);
    try {
      const activeRaw = this.activeFilter();
      const res = await this.api.listEntries({
        page: this.page(),
        page_size: this.pageSize(),
        ...(this.search().trim() ? { search: this.search().trim() } : {}),
        ...(this.matchModeFilter() ? { match_mode: this.matchModeFilter() } : {}),
        ...(activeRaw === '1' || activeRaw === '0' ? { is_active: Number(activeRaw) } : {}),
      });
      this.items.set(res.items ?? []);
      this.total.set(Number(res.pagination?.total ?? 0));
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to load blacklist.');
    } finally {
      this.loading.set(false);
    }
  }
}
