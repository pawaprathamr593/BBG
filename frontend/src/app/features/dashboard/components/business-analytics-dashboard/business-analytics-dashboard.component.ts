import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { WorkspaceAnalyticsPageComponent } from '../../../business-workspace/analytics/pages/workspace-analytics-page/workspace-analytics-page.component';

@Component({
  selector: 'app-business-analytics-dashboard',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [WorkspaceAnalyticsPageComponent],
  templateUrl: './business-analytics-dashboard.component.html',
  styleUrl: './business-analytics-dashboard.component.scss',
})
export class BusinessAnalyticsDashboardComponent {
  readonly tenantId = input.required<number>();
}
