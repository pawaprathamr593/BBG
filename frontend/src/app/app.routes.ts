import { Routes } from '@angular/router';
import { WorkspaceLayout } from './features/workspace/workspace-layout';
import { authenticatedWorkspaceGuard } from './core/auth/authenticated-workspace.guard';
import { workspacePermissionGuard } from './core/workspace/workspace-permission.guard';

export const routes: Routes = [
  // Compatibility redirects for legacy/fragmented paths
  {
    path: 'workspace',
    pathMatch: 'full',
    redirectTo: 'dashboard/businesses',
  },
  {
    path: 'business/register',
    pathMatch: 'full',
    redirectTo: 'dashboard/businesses/register',
  },
  {
    path: 'business/team',
    pathMatch: 'full',
    redirectTo: 'dashboard/members',
  },
  {
    path: 'business/storefront',
    pathMatch: 'full',
    redirectTo: 'dashboard/storefront',
  },
  {
    path: 'business/subscriptions',
    pathMatch: 'full',
    redirectTo: 'dashboard/subscriptions',
  },
  {
    path: 'invite/accept',
    loadComponent: () =>
      import('./features/team-invitation/team-invitation-acceptance').then(
        (m) => m.TeamInvitationAcceptance,
      ),
    title: 'Accept team invitation | BBG',
  },
  {
    path: 'dashboard',
    component: WorkspaceLayout,
    canActivate: [authenticatedWorkspaceGuard],
    canActivateChild: [workspacePermissionGuard],
    children: [
      {
        path: '',
        loadComponent: () => import('./features/dashboard/dashboard').then((m) => m.Dashboard),
        title: 'BBG Dashboard | BBG',
      },
      {
        path: 'overview',
        pathMatch: 'full',
        redirectTo: '',
      },
      {
        path: 'businesses',
        pathMatch: 'full',
        loadComponent: () =>
          import('./features/business-workspace/business-workspace').then(
            (m) => m.BusinessWorkspace,
          ),
        title: 'My Businesses | BBG',
      },
      {
        path: 'businesses/register',
        loadComponent: () =>
          import('./features/business-registration/business-registration').then(
            (m) => m.BusinessRegistration,
          ),
        title: 'Register Business | BBG',
      },
      {
        path: 'catalogue',
        loadComponent: () => import('./features/catalogue/catalogue').then((m) => m.Catalogue),
        title: 'Product Catalogue | BBG',
      },
      {
        path: 'moderation',
        loadComponent: () =>
          import('./features/moderation/pages/moderation-page/moderation-page.component').then(
            (m) => m.ModerationPageComponent,
          ),
        data: { scope: 'ADMIN' },
        title: 'Content Moderation | BBG',
      },
      {
        path: 'business-moderation',
        loadComponent: () =>
          import('./features/moderation/pages/moderation-page/moderation-page.component').then(
            (m) => m.ModerationPageComponent,
          ),
        data: { scope: 'OWNER' },
        title: 'Business Content Moderation | BBG',
      },
      {
        path: 'blacklist',
        loadComponent: () =>
          import('./features/blacklist/pages/blacklist-admin-page.component').then(
            (m) => m.BlacklistAdminPageComponent,
          ),
        title: 'Blacklisted Words | BBG',
      },
      {
        path: ':section',
        loadComponent: () =>
          import('./features/dashboard/dashboard-module').then((m) => m.DashboardModule),
        title: 'BBG Account & Business Module | BBG',
      },
    ],
  },
  {
    path: '',
    pathMatch: 'full',
    loadComponent: () =>
      import('./features/marketplace/home/marketplace-home').then((m) => m.MarketplaceHome),
    title: 'BBG | Discover Businesses & Products',
  },
  {
    path: 'businesses',
    pathMatch: 'full',
    loadComponent: () =>
      import('./features/marketplace/businesses/business-directory').then(
        (m) => m.BusinessDirectory,
      ),
    title: 'Discover Businesses | BBG',
  },
  {
    path: 'store/:businessSlug',
    loadComponent: () =>
      import('./features/storefront/storefront-layout').then((m) => m.StorefrontLayout),
    children: [
      {
        path: '',
        loadComponent: () =>
          import('./features/storefront/storefront-home').then((m) => m.StorefrontHome),
        title: 'Business storefront | BBG',
      },
      {
        path: 'products',
        loadComponent: () =>
          import('./features/storefront/storefront-section').then((m) => m.StorefrontSection),
        data: { section: 'products' },
        title: 'Products | BBG',
      },
      {
        path: 'products/:productSlug',
        loadComponent: () =>
          import('./features/storefront/storefront-product-detail').then(
            (m) => m.StorefrontProductDetail,
          ),
        title: 'Product details | BBG',
      },
      {
        path: 'promotions',
        loadComponent: () =>
          import('./features/storefront/storefront-section').then((m) => m.StorefrontSection),
        data: { section: 'promotions' },
        title: 'Offers & Promotions | BBG',
      },
      {
        path: 'about',
        loadComponent: () =>
          import('./features/storefront/storefront-section').then((m) => m.StorefrontSection),
        data: { section: 'about' },
        title: 'About the business | BBG',
      },
      {
        path: 'contact',
        pathMatch: 'full',
        redirectTo: 'about',
      },
      {
        path: 'login',
        loadComponent: () =>
          import('./features/storefront/storefront-login').then((m) => m.StorefrontLogin),
        title: 'Sign in | Storefront',
      },
    ],
  },
  {
    path: 'businesses/:identifier',
    loadComponent: () =>
      import('./features/marketplace/details/marketplace-item-placeholder').then(
        (m) => m.MarketplaceItemPlaceholder,
      ),
    data: { itemType: 'Business', directoryLink: '/businesses' },
    title: 'Business Details | BBG',
  },
  {
    path: 'products/:identifier',
    loadComponent: () =>
      import('./features/marketplace/details/marketplace-item-placeholder').then(
        (m) => m.MarketplaceItemPlaceholder,
      ),
    data: { itemType: 'Product', directoryLink: '/products' },
    title: 'Product Details | BBG',
  },
  {
    path: 'products',
    pathMatch: 'full',
    loadComponent: () =>
      import('./features/marketplace/products/product-directory').then((m) => m.ProductDirectory),
    title: 'Explore Products | BBG',
  },
  { path: 'categories', pathMatch: 'full', redirectTo: 'products' },
  {
    path: 'promotions/:id',
    loadComponent: () =>
      import('./features/marketplace/promotions/promotion-detail/promotion-detail').then(
        (m) => m.PromotionDetail,
      ),
    title: 'Promotion Details | BBG',
  },
  {
    path: 'promotions',
    loadComponent: () =>
      import('./features/marketplace/promotions/promotion-feed').then((m) => m.PromotionFeed),
    title: 'Business Promotions | BBG',
  },
  {
    path: 'about',
    loadComponent: () =>
      import('./features/marketplace/about/marketplace-about').then((m) => m.MarketplaceAbout),
    title: 'About BBG',
  },
  {
    path: 'login',
    loadComponent: () => import('./features/auth/pages/login/login').then((m) => m.Login),
    title: 'Sign in | BBG',
  },
  {
    path: 'register',
    loadComponent: () => import('./features/auth/pages/register/register').then((m) => m.Register),
    title: 'Create account | BBG',
  },
  {
    path: 'auth/social/callback',
    loadComponent: () =>
      import('./features/auth/pages/social-callback/social-callback').then(
        (m) => m.SocialAuthCallback,
      ),
    title: 'Complete sign-in | BBG',
  },
  { path: '**', redirectTo: '' },
];
