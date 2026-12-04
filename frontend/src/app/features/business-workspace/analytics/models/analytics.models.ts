import type {
  AnalyticsActivityItem,
  AnalyticsMetricsMap,
  AnalyticsTimeSeriesPoint,
  AnalyticsTopProduct,
  AnalyticsTopPromotion,
} from '../../../../core/dashboard/dashboard-api.service';

export type AnalyticsPeriodPreset =
  | 'today'
  | 'yesterday'
  | '7d'
  | '30d'
  | '90d'
  | 'this_month'
  | 'previous_month'
  | 'this_year'
  | 'all'
  | 'custom';

export type AnalyticsExportFormat = 'pdf' | 'xlsx' | 'csv';

export interface AnalyticsFilterState {
  period: AnalyticsPeriodPreset;
  date_from: string;
  date_to: string;
  order_status: string;
  payment_status: string;
  order_channel: string;
}

export interface AnalyticsPermissionsMap {
  dashboard: boolean;
  sales: boolean;
  financial: boolean;
  expenses: boolean;
  customers: boolean;
  products: boolean;
  operations: boolean;
  enquiries: boolean;
  engagement: boolean;
  promotions: boolean;
  export: boolean;
}

export interface AnalyticsReportingPeriod {
  preset: AnalyticsPeriodPreset | string;
  date_from: string | null;
  date_to: string | null;
  previous_from: string | null;
  previous_to: string | null;
  inclusive: boolean;
  timezone: string;
}

export interface SalesAnalyticsData {
  summary: {
    total_orders: number;
    total_sales: number;
    avg_order_value: number;
    total_discount: number;
    total_tax: number;
  };
  previous_summary: {
    total_orders: number;
    total_sales: number;
    avg_order_value: number;
  } | null;
  daily_trend: Array<{ date: string; sales_amount: number; orders_count: number }>;
  by_channel: Array<{ channel: string; sales_amount: number; orders_count: number }>;
  top_products: Array<{
    product_id: number;
    product_name: string;
    units_sold: number;
    revenue: number;
    orders_count: number;
  }>;
  by_category: Array<{
    category_name: string;
    revenue: number;
    units_sold: number;
    orders_count: number;
  }>;
}

export interface FinancialAnalyticsData {
  currency: string;
  summary: {
    payments_received: number;
    received_count: number;
    pending_payments: number;
    pending_count: number;
    refunds_total: number;
    refunds_count: number;
    total_expenses: number | null;
    expenses_count: number | null;
    previous_payments_received: number | null;
  };
  by_method: Array<{ method: string; amount: number; count: number }>;
  by_status: Array<{ status: string; amount: number; count: number }>;
  expense_categories: Array<{ category_name: string; amount: number; count: number }>;
  income_vs_expense: Array<{ month: string; income: number; expense: number | null }>;
  financial_flow: {
    recorded_order_value: number | null;
    confirmed_payments: number;
    pending_payments: number;
    refunds_total: number;
    total_expenses: number | null;
  };
}

export interface CustomerAnalyticsData {
  summary: {
    total_customers: number;
    new_customers: number;
    previous_new_customers: number | null;
    customers_with_orders: number;
    returning_customers: number;
    new_ordering_customers: number;
  };
  growth_series: Array<{ date: string; new_customers: number }>;
  top_customers: Array<{
    customer_id: number;
    customer_code: string;
    display_name: string;
    customer_type: string;
    orders_count: number;
    total_spent: number;
    last_order_on: string;
  }>;
}

export interface ProductAnalyticsData {
  summary: {
    total_products: number;
    active_products: number;
    published_products: number;
    unpublished_products: number;
  };
  category_breakdown: Array<{
    category_name: string;
    products_count: number;
    published_count: number;
  }>;
  product_performance: Array<{
    id: number;
    product_code: string;
    product_name: string;
    publication_status: string;
    product_status: string;
    views_count: number;
  }>;
}

export interface OperationsAnalyticsData {
  order_lifecycle: {
    total: number;
    stages: Array<{ stage: string; count: number; percent: number }>;
  } | null;
  fulfilment_breakdown: Array<{ status: string; count: number }>;
  enquiry_funnel: {
    received: number;
    pending: number;
    responded: number;
    closed: number;
    response_rate: number;
  } | null;
}

export interface EngagementAnalyticsSection {
  metrics: AnalyticsMetricsMap;
  previous_metrics: AnalyticsMetricsMap | null;
  enquiry_breakdown: { PENDING: number; RESPONDED: number; CLOSED: number };
  time_series: AnalyticsTimeSeriesPoint[];
  top_products: AnalyticsTopProduct[];
  top_promotions: AnalyticsTopPromotion[];
  recent_activity: AnalyticsActivityItem[];
}

export interface WorkspaceAnalyticsResponse {
  tenant_id: number;
  business_name: string;
  currency: string;
  date_from: string | null;
  date_to: string | null;
  generated_at: string;
  reporting_period: AnalyticsReportingPeriod;
  permissions: AnalyticsPermissionsMap;
  sections: {
    sales: SalesAnalyticsData | null;
    financial: FinancialAnalyticsData | null;
    customers: CustomerAnalyticsData | null;
    products: ProductAnalyticsData | null;
    operations: OperationsAnalyticsData | null;
    engagement: EngagementAnalyticsSection | null;
  };
  section_errors: Record<string, string>;
}

export interface AnalyticsExportPayload {
  filename: string;
  mime_type: string;
  content_base64: string;
}
