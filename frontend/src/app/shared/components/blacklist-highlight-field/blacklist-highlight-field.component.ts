import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  computed,
  input,
  output,
  viewChild,
} from '@angular/core';
import { BlacklistMatchRange, BlacklistTextSegment } from '../../../core/blacklist/blacklist.models';

@Component({
  selector: 'app-blacklist-highlight-field',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './blacklist-highlight-field.component.html',
  styleUrl: './blacklist-highlight-field.component.scss',
})
export class BlacklistHighlightFieldComponent {
  readonly value = input<string>('');
  readonly matches = input<BlacklistMatchRange[]>([]);
  readonly multiline = input<boolean>(false);
  readonly rows = input<number>(4);
  readonly maxlength = input<number>(3000);
  readonly placeholder = input<string>('');
  readonly ariaLabel = input<string>('Text input');
  readonly disabled = input<boolean>(false);

  readonly valueChange = output<string>();

  private readonly backdropRef = viewChild<ElementRef<HTMLDivElement>>('backdrop');

  protected readonly hasMatches = computed(() => this.matches().length > 0);

  protected readonly segments = computed<BlacklistTextSegment[]>(() => {
    const val = this.value() ?? '';
    const matches = this.matches();
    if (!val) return [];
    if (matches.length === 0) return [{ text: val, highlighted: false }];

    const chars = Array.from(val);
    const out: BlacklistTextSegment[] = [];
    let cursor = 0;
    for (const m of matches) {
      const start = Math.max(cursor, Math.min(chars.length, m.start));
      const end = Math.max(start, Math.min(chars.length, m.end));
      if (start > cursor) {
        out.push({ text: chars.slice(cursor, start).join(''), highlighted: false });
      }
      if (end > start) {
        out.push({
          text: chars.slice(start, end).join(''),
          highlighted: true,
          term: m.term,
        });
      }
      cursor = end;
    }
    if (cursor < chars.length) {
      out.push({ text: chars.slice(cursor).join(''), highlighted: false });
    }
    return out;
  });

  protected onInput(event: Event): void {
    const el = event.target as HTMLInputElement | HTMLTextAreaElement;
    this.valueChange.emit(el.value);
  }

  protected onScroll(event: Event): void {
    const el = event.target as HTMLElement;
    const backdrop = this.backdropRef()?.nativeElement;
    if (backdrop) {
      backdrop.scrollTop = el.scrollTop;
      backdrop.scrollLeft = el.scrollLeft;
    }
  }
}
