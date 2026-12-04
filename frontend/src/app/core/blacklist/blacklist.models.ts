export type BlacklistMatchMode = 'EXACT_WORD' | 'PHRASE' | 'SUBSTRING';

export interface BlacklistMatchRange {
  term: string;
  matched_text: string;
  start: number;
  end: number;
}

export interface BlacklistFieldError {
  message: string;
  detected_terms: string[];
  matches: BlacklistMatchRange[];
}

export interface BlacklistValidationResult {
  valid: boolean;
  code?: string;
  message?: string;
  errors: Record<string, BlacklistFieldError>;
}

export interface BlacklistEntry {
  id: number;
  term: string;
  normalized_term: string;
  match_mode: BlacklistMatchMode;
  is_active: number;
  notes: string | null;
  created_by?: number | null;
  created_by_name?: string | null;
  created_on: string;
  updated_by?: number | null;
  updated_by_name?: string | null;
  updated_on: string;
}

export interface BlacklistListResponse {
  items: BlacklistEntry[];
  pagination: {
    page: number;
    page_size: number;
    total: number;
  };
}

export interface BlacklistDetectedItem {
  field: string;
  fieldLabel: string;
  term: string;
  matches: BlacklistMatchRange[];
}

export interface BlacklistTextSegment {
  text: string;
  highlighted: boolean;
  term?: string;
}
