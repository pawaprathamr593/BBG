import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { Params, RouterLink, RouterLinkActive } from '@angular/router';

export type PublicBottomNavIcon =
  | 'home'
  | 'businesses'
  | 'products'
  | 'promotions'
  | 'about'
  | 'marketplace'
  | 'profile';

export interface PublicBottomNavItem {
  label: string;
  icon: PublicBottomNavIcon;
  commands?: Array<string | number>;
  queryParams?: Params | null;
  exact?: boolean;
  action?: () => void;
  active?: boolean;
}

@Component({
  selector: 'app-public-bottom-nav',
  standalone: true,
  imports: [RouterLink, RouterLinkActive],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './public-bottom-nav.component.html',
  styleUrl: './public-bottom-nav.component.scss',
})
export class PublicBottomNavComponent {
  readonly items = input.required<readonly PublicBottomNavItem[]>();
  readonly ariaLabel = input<string>('Mobile navigation');
}
