import { TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { BlacklistApiService } from './blacklist-api.service';
import { BlacklistFormChecker } from './blacklist-field-checker';
import { BlacklistHighlightFieldComponent } from '../../shared/components/blacklist-highlight-field/blacklist-highlight-field.component';
import { BlacklistSummaryComponent } from '../../shared/components/blacklist-summary/blacklist-summary.component';

describe('Centralized Blacklisted Words Blocker UI', () => {
  const apiMock = {
    validateFields: vi.fn(),
    extractBlacklistError: vi.fn(),
  };

  beforeEach(() => {
    vi.clearAllMocks();
    TestBed.configureTestingModule({
      imports: [BlacklistSummaryComponent, BlacklistHighlightFieldComponent],
      providers: [{ provide: BlacklistApiService, useValue: apiMock }],
    });
  });

  it('detects restricted terms, computes inline highlight segments, and clears when fixed', async () => {
    const checker = new BlacklistFormChecker(apiMock as unknown as BlacklistApiService, {
      product_name: 'Product name',
      description: 'Description',
    });

    apiMock.validateFields.mockResolvedValue({
      valid: false,
      code: 'BLACKLISTED_CONTENT',
      message: 'Your content contains restricted words or phrases.',
      errors: {
        description: {
          message: 'Please edit the restricted content.',
          detected_terms: ['scam'],
          matches: [{ term: 'scam', matched_text: 'scam', start: 5, end: 9 }],
        },
      },
    });

    await checker.checkNow({ product_name: 'Honey', description: 'Pure scam honey' });
    expect(checker.hasErrors()).toBe(true);
    expect(checker.detectedItems()).toEqual([
      {
        field: 'description',
        fieldLabel: 'Description',
        term: 'scam',
        matches: [{ term: 'scam', matched_text: 'scam', start: 5, end: 9 }],
      },
    ]);

    const segments = checker.segmentsFor('description', 'Pure scam honey');
    expect(segments).toEqual([
      { text: 'Pure ', highlighted: false },
      { text: 'scam', highlighted: true, term: 'scam' },
      { text: ' honey', highlighted: false },
    ]);

    apiMock.validateFields.mockResolvedValue({ valid: true, errors: {} });
    await checker.checkNow({ product_name: 'Honey', description: 'Pure raw honey' });
    expect(checker.hasErrors()).toBe(false);
    expect(checker.detectedItems()).toEqual([]);
  });

  it('renders restricted terms in BlacklistSummaryComponent and marks in BlacklistHighlightFieldComponent', () => {
    const summaryFixture = TestBed.createComponent(BlacklistSummaryComponent);
    summaryFixture.componentRef.setInput('items', [
      {
        field: 'description',
        fieldLabel: 'Description',
        term: 'fake offer',
        matches: [{ term: 'fake offer', matched_text: 'fake offer', start: 0, end: 10 }],
      },
    ]);
    summaryFixture.detectChanges();
    const summaryText = (summaryFixture.nativeElement as HTMLElement).textContent ?? '';
    expect(summaryText).toContain('Restricted words detected');
    expect(summaryText).toContain('fake offer');
    expect(summaryText).toContain('Description');

    const fieldFixture = TestBed.createComponent(BlacklistHighlightFieldComponent);
    fieldFixture.componentRef.setInput('value', 'This fake offer ends today');
    fieldFixture.componentRef.setInput('matches', [
      { term: 'fake offer', matched_text: 'fake offer', start: 5, end: 15 },
    ]);
    fieldFixture.detectChanges();
    const mark = (fieldFixture.nativeElement as HTMLElement).querySelector('mark.bw-inline-mark');
    expect(mark?.textContent).toBe('fake offer');
  });
});
