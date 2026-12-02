import { Component, signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { describe, expect, it, beforeEach } from 'vitest';
import { WorkspaceDrawer } from './workspace-drawer';

@Component({
  standalone: true,
  imports: [WorkspaceDrawer],
  template: `
    <app-workspace-drawer
      [open]="open()"
      title="Business Application Details"
      description="Review structured entity details."
      eyebrow="RECORD DETAILS"
      status="APPROVED"
      width="wide"
      (closed)="open.set(false)"
    >
      <div class="drawer-test-body">Structured body content</div>
      <footer workspace-drawer-footer>
        <button type="button" class="bbg-btn-secondary" (click)="open.set(false)">Close</button>
      </footer>
    </app-workspace-drawer>
  `,
})
class DrawerHostComponent {
  readonly open = signal(true);
}

describe('WorkspaceDrawer Component', () => {
  let fixture: ComponentFixture<DrawerHostComponent>;
  let host: DrawerHostComponent;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [DrawerHostComponent],
    }).compileComponents();

    fixture = TestBed.createComponent(DrawerHostComponent);
    host = fixture.componentInstance;
    fixture.detectChanges();
  });

  it('renders header eyebrow, status badge, title, wide class, body, and sticky footer', () => {
    const el: HTMLElement = fixture.nativeElement;
    const aside = el.querySelector('.workspace-drawer');
    expect(aside).toBeTruthy();
    expect(aside?.classList.contains('workspace-drawer-wide')).toBe(true);
    expect(el.textContent).toContain('RECORD DETAILS');
    expect(el.textContent).toContain('APPROVED');
    expect(el.textContent).toContain('Business Application Details');
    expect(el.textContent).toContain('Structured body content');
    expect(el.querySelector('[workspace-drawer-footer]')).toBeTruthy();

    const backdrop = el.querySelector('.workspace-drawer-backdrop') as HTMLElement;
    expect(backdrop).toBeTruthy();
    const backdropStyles = getComputedStyle(backdrop);
    const drawerStyles = getComputedStyle(aside as HTMLElement);
    expect(backdropStyles.backdropFilter || 'none').toBe('none');
    expect(drawerStyles.backdropFilter || 'none').toBe('none');
  });

  it('closes on Escape key press and backdrop click', () => {
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    fixture.detectChanges();
    expect(host.open()).toBe(false);

    host.open.set(true);
    fixture.detectChanges();
    const backdrop = fixture.nativeElement.querySelector('.workspace-drawer-backdrop') as HTMLElement;
    backdrop.click();
    fixture.detectChanges();
    expect(host.open()).toBe(false);
  });
});
