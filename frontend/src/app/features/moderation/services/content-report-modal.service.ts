import { Injectable, inject, signal } from '@angular/core';
import { AuthDialogService } from '../../../core/auth/auth-dialog.service';
import { AuthService } from '../../../core/auth/auth.service';
import { ReportTargetContext } from '../models/moderation.model';

@Injectable({ providedIn: 'root' })
export class ContentReportModalService {
  private readonly auth = inject(AuthService);
  private readonly authDialog = inject(AuthDialogService);

  readonly target = signal<ReportTargetContext | null>(null);

  open(context: ReportTargetContext): void {
    if (!this.auth.isAuthenticated()) {
      this.authDialog.open('Sign in to report this content.');
      return;
    }
    this.target.set(context);
  }

  close(): void {
    this.target.set(null);
  }
}
