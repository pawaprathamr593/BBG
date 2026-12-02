export type ToastType = 'success' | 'error' | 'warning' | 'info';

export const TOAST_DURATIONS_MS: Readonly<Record<ToastType, number>> = {
  success: 4000,
  error: 7000,
  warning: 6000,
  info: 5000,
};

export interface ToastAction {
  label: string;
  callback: () => void;
}

export interface ToastOptions {
  title?: string;
  durationMs?: number;
  action?: ToastAction;
  dedupeKey?: string;
  collapsed?: boolean;
}

export interface ToastRecord {
  id: string;
  type: ToastType;
  title: string;
  message: string;
  durationMs: number;
  remainingMs: number;
  progressPercent: number;
  paused: boolean;
  manuallyPaused: boolean;
  collapsed: boolean;
  leaving: boolean;
  createdAt: number;
  dedupeKey: string;
  action?: ToastAction;
}

export type ConfirmationType = 'standard' | 'destructive' | 'warning' | 'info';

export interface ConfirmationOptions {
  type?: ConfirmationType;
  title: string;
  message: string;
  consequences?: string;
  confirmText?: string;
  cancelText?: string;
  requireReason?: boolean;
  reasonLabel?: string;
  reasonPlaceholder?: string;
  initialReason?: string;
  typedConfirmationText?: string;
  typedConfirmationLabel?: string;
  dismissOnBackdrop?: boolean;
  onConfirm?: (reason?: string) => Promise<void> | void;
}

export interface ConfirmationResult {
  confirmed: boolean;
  reason?: string;
}
