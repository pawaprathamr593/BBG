import { ChangeDetectionStrategy, Component, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import type {
  AnalyticsExportFormat,
  AnalyticsFilterState,
  AnalyticsPeriodPreset,
} from '../../models/analytics.models';

@Component({
  selector: 'app-analytics-toolbar',
  standalone: true,
  imports: [FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './analytics-toolbar.component.html',
  styleUrl: './analytics-toolbar.component.scss',
})
export class AnalyticsToolbarComponent {
  readonly filters = input.required<AnalyticsFilterState>();
  readonly loading = input(false);
  readonly canExport = input(false);
  readonly exporting = input<AnalyticsExportFormat | null>(null);
  readonly showOrderFilters = input(false);
  readonly showPaymentFilter = input(false);

  readonly periodChanged = output<AnalyticsPeriodPreset>();
  readonly customRangeApplied = output<{ dateFrom: string; dateTo: string }>();
  readonly subFilterChanged = output<{
    key: 'order_status' | 'payment_status' | 'order_channel';
    value: string;
  }>();
  readonly refreshed = output<void>();
  readonly resetRequested = output<void>();
  readonly exported = output<AnalyticsExportFormat>();

  readonly customFrom = signal('');
  readonly customTo = signal('');
  readonly dateError = signal('');
  readonly exportMenuOpen = signal(false);

  readonly periodOptions: ReadonlyArray<{ key: AnalyticsPeriodPreset; label: string }> = [
    { key: 'today', label: 'Today' },
    { key: 'yesterday', label: 'Yesterday' },
    { key: '7d', label: '7 days' },
    { key: '30d', label: '30 days' },
    { key: '90d', label: '90 days' },
    { key: 'this_month', label: 'This month' },
    { key: 'previous_month', label: 'Prev month' },
    { key: 'this_year', label: 'This year' },
    { key: 'all', label: 'All time' },
  ];

  selectPreset(preset: AnalyticsPeriodPreset): void {
    this.dateError.set('');
    this.periodChanged.emit(preset);
  }

  applyCustom(): void {
    const from = this.customFrom();
    const to = this.customTo();
    if (!from || !to) {
      this.dateError.set('Select both start and end dates.');
      return;
    }
    if (from > to) {
      this.dateError.set('Start date cannot be after end date.');
      return;
    }
    this.dateError.set('');
    this.customRangeApplied.emit({ dateFrom: from, dateTo: to });
  }

  onSubFilter(key: 'order_status' | 'payment_status' | 'order_channel', value: string): void {
    this.subFilterChanged.emit({ key, value });
  }

  triggerExport(format: AnalyticsExportFormat): void {
    this.exportMenuOpen.set(false);
    this.exported.emit(format);
  }
}
