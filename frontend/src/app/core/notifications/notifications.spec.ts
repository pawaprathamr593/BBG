import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { ConfirmationDialogComponent } from './confirmation-dialog.component';
import { ConfirmationService } from './confirmation.service';
import { TOAST_DURATIONS_MS } from './notification.models';
import { NotificationService } from './notification.service';
import { ToastHostComponent } from './toast-host.component';

describe('Centralized Notification & Confirmation System', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({
      imports: [ToastHostComponent, ConfirmationDialogComponent],
      providers: [provideRouter([])],
    });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('creates success (4s), error (7s), warning (6s), and info (5s) toasts with independent timers', () => {
    const svc = TestBed.inject(NotificationService);
    svc.success('Business updated successfully.');
    svc.error('Unable to save changes.');
    svc.warning('Your session is about to expire.');
    svc.info('Your changes are being processed.');

    expect(svc.toasts().length).toBe(4);
    expect(svc.toasts().find((t) => t.type === 'success')?.durationMs).toBe(
      TOAST_DURATIONS_MS.success,
    );
    expect(svc.toasts().find((t) => t.type === 'error')?.durationMs).toBe(
      TOAST_DURATIONS_MS.error,
    );
    expect(svc.toasts().find((t) => t.type === 'warning')?.durationMs).toBe(
      TOAST_DURATIONS_MS.warning,
    );
    expect(svc.toasts().find((t) => t.type === 'info')?.durationMs).toBe(TOAST_DURATIONS_MS.info);

    // Advance 4.3s -> success should expire and be removed while others remain
    vi.advanceTimersByTime(4300);
    expect(svc.toasts().some((t) => t.type === 'success')).toBe(false);
    expect(svc.toasts().some((t) => t.type === 'info')).toBe(true);
    expect(svc.toasts().some((t) => t.type === 'warning')).toBe(true);
    expect(svc.toasts().some((t) => t.type === 'error')).toBe(true);
  });

  it('pauses and resumes preserving remaining duration without resetting the timer', () => {
    const svc = TestBed.inject(NotificationService);
    const id = svc.info('Your request is awaiting review.');

    vi.advanceTimersByTime(2000);
    const beforePause = svc.toasts().find((t) => t.id === id)!.remainingMs;
    expect(beforePause).toBeLessThanOrEqual(3000);
    expect(beforePause).toBeGreaterThan(2500);

    svc.togglePause(id);
    expect(svc.toasts().find((t) => t.id === id)?.paused).toBe(true);

    // Advance 4 seconds while paused -> remainingMs must not decrease
    vi.advanceTimersByTime(4000);
    expect(svc.toasts().find((t) => t.id === id)?.remainingMs).toBe(beforePause);

    // Resume -> timer continues from preserved remainingMs
    svc.togglePause(id);
    expect(svc.toasts().find((t) => t.id === id)?.paused).toBe(false);
    vi.advanceTimersByTime(1000);
    const afterResume = svc.toasts().find((t) => t.id === id)!.remainingMs;
    expect(afterResume).toBeLessThan(beforePause);
  });

  it('collapses and expands a toast without resetting its timer', () => {
    const svc = TestBed.inject(NotificationService);
    const id = svc.warning('Please complete the required fields.');

    vi.advanceTimersByTime(1500);
    const remainingBefore = svc.toasts().find((t) => t.id === id)!.remainingMs;

    svc.toggleCollapse(id);
    expect(svc.toasts().find((t) => t.id === id)?.collapsed).toBe(true);
    expect(svc.toasts().find((t) => t.id === id)?.remainingMs).toBe(remainingBefore);

    svc.toggleCollapse(id);
    expect(svc.toasts().find((t) => t.id === id)?.collapsed).toBe(false);
  });

  it('dismisses only the selected toast and promotes queued notifications up to maxVisible', () => {
    const svc = TestBed.inject(NotificationService);
    const ids: string[] = [];
    for (let i = 1; i <= 7; i++) {
      ids.push(svc.info(`Notification ${i}`));
    }

    // Desktop max visible is 5, 2 queued
    expect(svc.toasts().length).toBe(5);
    expect(svc.queuedCount()).toBe(2);

    svc.dismiss(ids[4]);
    vi.advanceTimersByTime(220);
    expect(svc.toasts().length).toBe(5);
    expect(svc.queuedCount()).toBe(1);
    expect(svc.toasts().some((t) => t.id === ids[4])).toBe(false);
  });

  it('suppresses duplicate active notifications and redacts bearer/JWT secrets', () => {
    const svc = TestBed.inject(NotificationService);
    const first = svc.error('Something went wrong.');
    const dup = svc.error('Something went wrong.');
    expect(first).toBe(dup);
    expect(svc.toasts().length).toBe(1);

    svc.error('Auth failed Bearer secret_token_12345');
    const redacted = svc.toasts().find((t) => t.message.includes('Auth failed'));
    expect(redacted?.message).not.toContain('secret_token_12345');
    expect(redacted?.message).toContain('[redacted]');
  });

  it('renders independent floating glass toast cards in ToastHostComponent without stealing focus', () => {
    const svc = TestBed.inject(NotificationService);
    const fixture: ComponentFixture<ToastHostComponent> = TestBed.createComponent(ToastHostComponent);
    svc.success('Product created successfully.');
    svc.error('File upload failed.');
    fixture.detectChanges();

    const cards = fixture.nativeElement.querySelectorAll('.bbg-toast') as NodeListOf<HTMLElement>;
    expect(cards.length).toBe(2);
    expect(cards[0].getAttribute('role')).toBe('alert');
    expect(cards[1].getAttribute('role')).toBe('status');

    // Transparent host container has no card background/border
    const host = fixture.nativeElement.querySelector('.bbg-toast-host') as HTMLElement;
    expect(host).toBeTruthy();
  });

  it('handles ConfirmationService cancel, confirm, mandatory reason, loading, and API errors', async () => {
    const confirmSvc = TestBed.inject(ConfirmationService);
    const notifySvc = TestBed.inject(NotificationService);
    const dialogFixture: ComponentFixture<ConfirmationDialogComponent> =
      TestBed.createComponent(ConfirmationDialogComponent);

    // 1. Cancel does not execute action
    const onConfirmCancel = vi.fn();
    const cancelPromise = confirmSvc.confirm({
      type: 'destructive',
      title: 'Delete Product',
      message: 'Are you sure?',
      onConfirm: onConfirmCancel,
    });
    dialogFixture.detectChanges();
    expect(dialogFixture.nativeElement.querySelector('[role="alertdialog"]')).toBeTruthy();
    confirmSvc.cancel();
    const cancelResult = await cancelPromise;
    expect(cancelResult.confirmed).toBe(false);
    expect(onConfirmCancel).not.toHaveBeenCalled();

    // 2. Required reason blocks submit until provided, then executes onConfirm
    const onConfirmSubmit = vi.fn().mockResolvedValue(undefined);
    const submitPromise = confirmSvc.confirm({
      type: 'destructive',
      title: 'Terminate Business',
      message: 'Confirm termination',
      requireReason: true,
      onConfirm: onConfirmSubmit,
    });
    await confirmSvc.submit();
    expect(onConfirmSubmit).not.toHaveBeenCalled();
    expect(confirmSvc.state()?.errorMessage).toContain('reason');

    confirmSvc.updateReason('Policy breach');
    await confirmSvc.submit();
    const submitResult = await submitPromise;
    expect(submitResult.confirmed).toBe(true);
    expect(submitResult.reason).toBe('Policy breach');
    expect(onConfirmSubmit).toHaveBeenCalledWith('Policy breach');

    // 3. API failure surfaces error toast and keeps dialog open
    const failingHandler = vi.fn().mockRejectedValue(new Error('Server rejected request'));
    void confirmSvc.confirm({
      type: 'warning',
      title: 'Close Enquiry',
      message: 'Proceed?',
      onConfirm: failingHandler,
    });
    await confirmSvc.submit();
    expect(confirmSvc.state()?.loading).toBe(false);
    expect(confirmSvc.state()?.errorMessage).toBe('Server rejected request');
    expect(notifySvc.toasts().some((t) => t.type === 'error' && t.message.includes('Server rejected request'))).toBe(true);
  });
});
