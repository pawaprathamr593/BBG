import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { PublicBottomNavComponent, PublicBottomNavItem } from './public-bottom-nav.component';

@Component({ standalone: true, template: '<p>Dummy</p>' })
class DummyPageComponent {}

@Component({
  standalone: true,
  imports: [PublicBottomNavComponent],
  template: `<app-public-bottom-nav [items]="items" ariaLabel="Test nav" />`,
})
class TestHostComponent {
  items: PublicBottomNavItem[] = [
    { label: 'Home', commands: ['/'], icon: 'home', exact: true },
    { label: 'Businesses', commands: ['/businesses'], icon: 'businesses' },
    { label: 'Products', commands: ['/products'], icon: 'products' },
    { label: 'Promotions', commands: ['/promotions'], icon: 'promotions' },
    { label: 'About', commands: ['/about'], icon: 'about' },
  ];
}

describe('PublicBottomNavComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [TestHostComponent, DummyPageComponent],
      providers: [
        provideRouter([
          { path: '', component: DummyPageComponent },
          { path: 'businesses', component: DummyPageComponent },
          { path: 'businesses/:id', component: DummyPageComponent },
          { path: 'products', component: DummyPageComponent },
          { path: 'products/:id', component: DummyPageComponent },
          { path: 'promotions', component: DummyPageComponent },
          { path: 'promotions/:id', component: DummyPageComponent },
          { path: 'about', component: DummyPageComponent },
          { path: 'login', component: DummyPageComponent },
        ]),
      ],
    }).compileComponents();
  });

  it('highlights Home only on exact root route and updates on nested routes', async () => {
    const router = TestBed.inject(Router);
    const fixture = TestBed.createComponent(TestHostComponent);

    await router.navigateByUrl('/');
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    const links = () =>
      Array.from(fixture.nativeElement.querySelectorAll('a.public-bottom-nav__item')) as HTMLAnchorElement[];

    expect(links()[0].classList.contains('is-active')).toBe(true);
    expect(links()[0].getAttribute('aria-current')).toBe('page');
    expect(links()[1].classList.contains('is-active')).toBe(false);

    // Nested business detail route highlights Businesses parent
    await router.navigateByUrl('/businesses/acme-co');
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(links()[0].classList.contains('is-active')).toBe(false);
    expect(links()[1].classList.contains('is-active')).toBe(true);
    expect(links()[1].getAttribute('aria-current')).toBe('page');

    // Non-nav route highlights nothing
    await router.navigateByUrl('/login');
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(links().some((el) => el.classList.contains('is-active'))).toBe(false);
    expect(links().some((el) => el.getAttribute('aria-current') === 'page')).toBe(false);
  });

  it('supports Storefront nested routes without false partial matches', async () => {
    const router = TestBed.inject(Router);
    router.resetConfig([
      { path: '', component: DummyPageComponent },
      { path: 'store/:businessSlug', component: DummyPageComponent },
      { path: 'store/:businessSlug/products', component: DummyPageComponent },
      { path: 'store/:businessSlug/products/:productSlug', component: DummyPageComponent },
      { path: 'store/:businessSlug/about', component: DummyPageComponent },
      { path: 'store/:businessSlug/login', component: DummyPageComponent },
    ]);

    const profileSpy = vi.fn();
    const fixture = TestBed.createComponent(TestHostComponent);
    fixture.componentInstance.items = [
      { label: 'Home', commands: ['/store', 'acme'], icon: 'home', exact: true },
      { label: 'Products', commands: ['/store', 'acme', 'products'], icon: 'products' },
      { label: 'About', commands: ['/store', 'acme', 'about'], icon: 'about' },
      { label: 'Profile', icon: 'profile', action: profileSpy, active: false },
    ];

    const links = () =>
      Array.from(fixture.nativeElement.querySelectorAll('a.public-bottom-nav__item')) as HTMLAnchorElement[];
    const buttons = () =>
      Array.from(fixture.nativeElement.querySelectorAll('button.public-bottom-nav__item')) as HTMLButtonElement[];

    await router.navigateByUrl('/store/acme/products/widget-1');
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(links()[0].classList.contains('is-active')).toBe(false);
    expect(links()[1].classList.contains('is-active')).toBe(true);
    expect(links()[1].getAttribute('aria-current')).toBe('page');
    expect(buttons().length).toBe(1);
    buttons()[0].click();
    expect(profileSpy).toHaveBeenCalledTimes(1);

    await router.navigateByUrl('/store/acme/login');
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(links().some((el) => el.classList.contains('is-active'))).toBe(false);
  });
});
