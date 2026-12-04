import { ComponentFixture, TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { AuthDialogService } from '../../core/auth/auth-dialog.service';
import { AuthService } from '../../core/auth/auth.service';
import { ConfirmationService, NotificationService } from '../../core/notifications';
import { ContentReportDialogComponent } from './components/content-report-dialog/content-report-dialog.component';
import { ReportDetailsDialogComponent } from './components/report-details-dialog/report-details-dialog.component';
import { ContentReportModalService } from './services/content-report-modal.service';
import { ModerationApiService } from './services/moderation-api.service';

describe('Centralized Content Reporting & Moderation UI', () => {
  const apiMock = {
    createReport: vi.fn(),
    listReports: vi.fn(),
    getReportDetail: vi.fn(),
    applyAction: vi.fn(),
  };

  beforeEach(() => {
    vi.clearAllMocks();
    TestBed.configureTestingModule({
      imports: [ContentReportDialogComponent, ReportDetailsDialogComponent],
      providers: [
        NotificationService,
        ConfirmationService,
        ContentReportModalService,
        { provide: ModerationApiService, useValue: apiMock },
        {
          provide: AuthService,
          useValue: { isAuthenticated: () => true },
        },
        {
          provide: AuthDialogService,
          useValue: { open: vi.fn() },
        },
      ],
    });
  });

  it('validates title/description and submits report via modal', async () => {
    const modal = TestBed.inject(ContentReportModalService);
    const fixture: ComponentFixture<ContentReportDialogComponent> = TestBed.createComponent(
      ContentReportDialogComponent,
    );

    modal.open({
      contentType: 'PRODUCT',
      contentId: 12,
      contentTitle: 'Organic Honey',
      businessName: 'Bavdhan Farms',
    });
    fixture.detectChanges();

    const comp = fixture.componentInstance as unknown as {
      reportTitle: { set: (v: string) => void };
      reportDescription: { set: (v: string) => void };
      titleError: () => string | null;
      descriptionError: () => string | null;
      submit: () => Promise<void>;
    };

    comp.reportTitle.set('  ');
    comp.reportDescription.set('short');
    await comp.submit();
    expect(comp.titleError()).toBeTruthy();
    expect(comp.descriptionError()).toBeTruthy();
    expect(apiMock.createReport).not.toHaveBeenCalled();

    apiMock.createReport.mockResolvedValue({ id: 77, report_status: 'OPEN' });
    comp.reportTitle.set('Misleading product weight');
    comp.reportDescription.set('The package weight in description does not match the image.');
    await comp.submit();

    expect(apiMock.createReport).toHaveBeenCalledWith({
      content_type: 'PRODUCT',
      content_id: 12,
      report_reason: 'SPAM',
      report_title: 'Misleading product weight',
      report_description: 'The package weight in description does not match the image.',
    });
    expect(modal.target()).toBeNull();
  });

  it('displays original report title and description in ReportDetailsDialog popup', async () => {
    apiMock.getReportDetail.mockResolvedValue({
      report: {
        report_id: 55,
        tenant_id: 3,
        reporter_user_id: 9,
        reporter_name: 'Asha',
        content_type: 'REVIEW',
        content_id: 18,
        report_reason: 'HARASSMENT_OR_ABUSE',
        report_title: 'Exact User Title',
        report_details: 'Exact user description preserved for moderators.',
        report_status: 'OPEN',
        resolution_reason: null,
        reviewed_by: null,
        reviewer_name: null,
        reviewed_on: null,
        escalated_on: null,
        created_on: '2026-12-04 10:00:00',
        updated_on: '2026-12-04 10:00:00',
        business_name: 'Bavdhan Farms',
        content_title: 'Review #18',
      },
      content: {
        available: false,
        content_id: 18,
        content_type: 'REVIEW',
        content_title: 'REVIEW #18 (Unavailable)',
        content_preview: '',
        business_name: 'Bavdhan Farms',
        content_status: 'DELETED',
        secondary_status: null,
        record_status: 'Z',
      },
      history: [],
      permitted_actions: ['MARK_UNDER_REVIEW', 'RESOLVE_REPORT'],
    });

    const fixture = TestBed.createComponent(ReportDetailsDialogComponent);
    fixture.componentRef.setInput('scope', 'OWNER');
    fixture.componentRef.setInput('reportId', 55);
    fixture.componentRef.setInput('tenantId', 3);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    const text = (fixture.nativeElement as HTMLElement).textContent ?? '';
    expect(text).toContain('Exact User Title');
    expect(text).toContain('Exact user description preserved for moderators.');
    expect(text).toContain('UNAVAILABLE / DELETED');
  });

  it('does not execute sensitive moderation action when confirmation is cancelled', async () => {
    const confirmSvc = TestBed.inject(ConfirmationService);
    vi.spyOn(confirmSvc, 'confirm').mockResolvedValue({ confirmed: false });
    apiMock.getReportDetail.mockResolvedValue({
      report: {
        report_id: 56,
        tenant_id: 3,
        reporter_user_id: 9,
        reporter_name: 'Asha',
        content_type: 'PRODUCT',
        content_id: 12,
        report_reason: 'SPAM',
        report_title: 'Spam listing',
        report_details: 'Contains spam links.',
        report_status: 'OPEN',
        resolution_reason: null,
        reviewed_by: null,
        reviewer_name: null,
        reviewed_on: null,
        escalated_on: null,
        created_on: '2026-12-04 10:00:00',
        updated_on: '2026-12-04 10:00:00',
        business_name: 'Bavdhan Farms',
        content_title: 'Honey',
      },
      content: {
        available: true,
        content_id: 12,
        content_type: 'PRODUCT',
        content_title: 'Honey',
        content_preview: '',
        business_name: 'Bavdhan Farms',
        content_status: 'PUBLISHED',
        secondary_status: 'ACTIVE',
        record_status: 'A',
      },
      history: [],
      permitted_actions: ['HIDE_CONTENT'],
    });

    const fixture = TestBed.createComponent(ReportDetailsDialogComponent);
    fixture.componentRef.setInput('scope', 'OWNER');
    fixture.componentRef.setInput('reportId', 56);
    fixture.componentRef.setInput('tenantId', 3);
    fixture.detectChanges();
    await fixture.whenStable();

    const comp = fixture.componentInstance as unknown as {
      selectedAction: { set: (v: string) => void };
      actionReason: { set: (v: string) => void };
      submitAction: () => Promise<void>;
    };
    comp.selectedAction.set('HIDE_CONTENT');
    comp.actionReason.set('Hiding spam product');
    await comp.submitAction();

    expect(apiMock.applyAction).not.toHaveBeenCalled();
  });
});
