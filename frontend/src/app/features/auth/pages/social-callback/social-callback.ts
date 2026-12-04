import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../../../core/auth/auth.service';
import { NotificationService } from '../../../../core/notifications/notification.service';

@Component({
  changeDetection: ChangeDetectionStrategy.OnPush,
  selector: 'app-social-auth-callback',
  imports: [RouterLink],
  templateUrl: './social-callback.html',
  styleUrl: '../login/login.scss',
})
export class SocialAuthCallback {
  private readonly auth = inject(AuthService);
  private readonly notifications = inject(NotificationService);
  private readonly router = inject(Router);

  readonly busy = signal(true);
  readonly error = signal('');

  constructor() {
    void this.completeSignIn();
  }

  private async completeSignIn(): Promise<void> {
    const params = new URLSearchParams(window.location.search);
    const providerError = params.get('error_description') || params.get('error');
    const code = params.get('code') || '';
    const state = params.get('state') || '';

    if (providerError) {
      this.error.set('Instagram sign-in was cancelled or could not be completed.');
      this.busy.set(false);
      return;
    }
    if (!code || !state) {
      this.error.set('The Instagram sign-in response is incomplete. Please try again.');
      this.busy.set(false);
      return;
    }

    try {
      await this.auth.completeInstagramLogin(code, state);
      this.notifications.success('Signed in with Instagram.');
      await this.router.navigateByUrl('/');
    } catch (error) {
      const msg = this.auth.errorMessage(error);
      this.error.set(msg);
      this.notifications.error(msg);
    } finally {
      this.busy.set(false);
    }
  }
}
