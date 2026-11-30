import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, ValidatorFn, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../../../core/auth/auth.service';
import { AuthUser, UpdateProfileRequest } from '../../../../core/auth/auth.models';

const contactMethodValidator: ValidatorFn = (control) => {
  const email = String(control.get('email')?.value ?? '').trim();
  const mobile = String(control.get('mobile')?.value ?? '').trim();
  return email || mobile ? null : { contactMethodRequired: true };
};

@Component({
  selector: 'app-consumer-profile',
  imports: [ReactiveFormsModule, RouterLink],
  templateUrl: './profile.html',
  styleUrl: './profile.scss',
})
export class ConsumerProfile implements OnInit {
  private readonly auth = inject(AuthService);
  private readonly formBuilder = inject(FormBuilder);
  protected readonly loading = signal(false);
  protected readonly saving = signal(false);
  protected readonly error = signal('');
  protected readonly notice = signal('');

  protected readonly form = this.formBuilder.nonNullable.group({
    full_name: ['', [Validators.required, Validators.maxLength(150)]],
    email: ['', [Validators.email, Validators.maxLength(190)]],
    mobile: ['', [Validators.maxLength(25)]],
  }, { validators: contactMethodValidator });

  ngOnInit(): void {
    const currentUser = this.auth.user();
    if (currentUser) this.patchForm(currentUser);
    void this.loadProfile();
  }

  protected async saveProfile(): Promise<void> {
    if (this.form.invalid || this.saving() || this.loading()) {
      this.form.markAllAsTouched();
      return;
    }

    const values = this.form.getRawValue();
    const payload: UpdateProfileRequest = {
      full_name: values.full_name.trim(),
      email: values.email.trim(),
      mobile: values.mobile.trim(),
    };

    this.saving.set(true);
    this.error.set('');
    this.notice.set('');
    try {
      const updated = await this.auth.updateProfile(payload);
      this.patchForm(updated);
      this.notice.set('Your BBG account profile has been updated.');
    } catch (cause) {
      this.error.set(this.auth.errorMessage(cause));
    } finally {
      this.saving.set(false);
    }
  }

  private async loadProfile(): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try {
      this.patchForm(await this.auth.loadProfile());
    } catch (cause) {
      this.error.set(this.auth.errorMessage(cause));
    } finally {
      this.loading.set(false);
    }
  }

  private patchForm(user: AuthUser): void {
    this.form.patchValue({
      full_name: user.full_name,
      email: user.email ?? '',
      mobile: user.mobile ?? '',
    });
    this.form.markAsPristine();
  }
}
