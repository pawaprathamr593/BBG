import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { BlacklistDetectedItem } from '../../../core/blacklist/blacklist.models';

@Component({
  selector: 'app-blacklist-summary',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './blacklist-summary.component.html',
  styleUrl: './blacklist-summary.component.scss',
})
export class BlacklistSummaryComponent {
  readonly items = input.required<BlacklistDetectedItem[]>();
  readonly message = input<string>(
    'Your content contains restricted words or phrases. Please edit the highlighted content before submitting.',
  );
}
