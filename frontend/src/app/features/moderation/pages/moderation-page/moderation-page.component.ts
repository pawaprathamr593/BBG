import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { WorkspaceContextService } from '../../../../core/workspace/workspace-context.service';
import { ModerationQueueComponent } from '../../components/moderation-queue/moderation-queue.component';
import { ModerationScope } from '../../models/moderation.model';

@Component({
  selector: 'app-moderation-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ModerationQueueComponent],
  template: `
    <app-moderation-queue [scope]="scope()" [tenantId]="tenantId()" />
  `,
})
export class ModerationPageComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly workspace = inject(WorkspaceContextService);

  protected readonly scope = computed<ModerationScope>(() =>
    this.route.snapshot.data['scope'] === 'ADMIN' ? 'ADMIN' : 'OWNER',
  );

  protected readonly tenantId = computed<number | null>(() =>
    this.scope() === 'OWNER' ? this.workspace.activeTenantId() : null,
  );
}
