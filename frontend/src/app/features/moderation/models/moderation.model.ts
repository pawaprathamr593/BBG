export type ReportableContentType = 'BUSINESS' | 'PRODUCT' | 'POST' | 'REVIEW' | 'COMMENT';

export type ModerationScope = 'OWNER' | 'ADMIN';

export type ModerationReportStatus =
  | 'OPEN'
  | 'PENDING'
  | 'UNDER_REVIEW'
  | 'ESCALATED'
  | 'RESOLVED'
  | 'ACTION_TAKEN'
  | 'REJECTED'
  | 'DISMISSED'
  | 'CLOSED';

export type ModerationActionType =
  | 'MARK_UNDER_REVIEW'
  | 'RESOLVE_REPORT'
  | 'REJECT_REPORT'
  | 'DISMISS_REPORT'
  | 'ESCALATE_TO_ADMIN'
  | 'HIDE_CONTENT'
  | 'RESTORE_CONTENT'
  | 'ADD_INTERNAL_NOTE'
  | 'CLOSE_REPORT';

export interface ReportReasonOption {
  code: string;
  label: string;
}

export const REPORT_REASONS: readonly ReportReasonOption[] = [
  { code: 'SPAM', label: 'Spam or unsolicited promotion' },
  { code: 'FRAUD_OR_SCAM', label: 'Fraud, scam, or deceptive billing' },
  { code: 'MISLEADING_INFO', label: 'Misleading information or pricing' },
  { code: 'FAKE_OR_IMPERSONATION', label: 'Fake profile or impersonation' },
  { code: 'INAPPROPRIATE_CONTENT', label: 'Inappropriate or offensive content' },
  { code: 'HARASSMENT_OR_ABUSE', label: 'Harassment or abusive language' },
  { code: 'COPYRIGHT_VIOLATION', label: 'Copyright or intellectual property violation' },
  { code: 'PROHIBITED_CONTENT', label: 'Prohibited or illegal item/service' },
  { code: 'FALSE_CLAIMS', label: 'False or unverified claims' },
  { code: 'OTHER', label: 'Other' },
];

export interface ReportTargetContext {
  contentType: ReportableContentType;
  contentId: number;
  contentTitle: string;
  businessName?: string | null;
  preview?: string | null;
}

export interface ModerationReportItem {
  report_id: number;
  tenant_id: number;
  reporter_user_id: number;
  reporter_name: string;
  content_type: ReportableContentType;
  content_id: number;
  report_reason: string;
  report_title: string | null;
  report_details: string | null;
  report_status: ModerationReportStatus;
  resolution_reason: string | null;
  internal_note?: string | null;
  reviewed_by: number | null;
  reviewer_name: string | null;
  reviewed_on: string | null;
  escalated_on: string | null;
  created_on: string;
  updated_on: string;
  business_name: string | null;
  content_title: string | null;
}

export interface ModerationContentSnapshot {
  available: boolean;
  content_id: number;
  content_type: ReportableContentType;
  content_title: string;
  content_preview: string;
  business_name: string | null;
  content_status: string | null;
  secondary_status: string | null;
  record_status: string;
}

export interface ModerationLogEntry {
  id: number;
  report_id: number | null;
  tenant_id: number | null;
  moderator_user_id: number;
  moderator_name: string;
  moderator_scope: string | null;
  target_type: string;
  target_id: number;
  action_type: string;
  previous_status: string | null;
  new_status: string | null;
  action_reason: string | null;
  internal_note: string | null;
  action_on: string;
}

export interface ModerationReportDetail {
  report: ModerationReportItem;
  content: ModerationContentSnapshot;
  history: ModerationLogEntry[];
  permitted_actions: ModerationActionType[];
}

export interface ModerationListFilters {
  page?: number;
  page_size?: number;
  tenant_id?: number | null;
  content_type?: string;
  report_status?: string;
  report_reason?: string;
  search?: string;
  date_from?: string;
  date_to?: string;
}

export interface ModerationListResponse {
  items: ModerationReportItem[];
  pagination: {
    page: number;
    page_size: number;
    total: number;
  };
  scope: ModerationScope;
}
