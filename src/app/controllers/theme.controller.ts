import { Injectable, PLATFORM_ID, inject, signal } from '@angular/core';
import { isPlatformBrowser } from '@angular/common';

@Injectable({ providedIn: 'root' })
export class ThemeController {
  private readonly browser = isPlatformBrowser(inject(PLATFORM_ID));
  readonly dark = signal(this.readTheme());
  constructor() { this.apply(); }
  toggle(): void { this.dark.update(value => !value); this.apply(); }
  private readTheme(): boolean { try { return this.browser && localStorage.getItem('camins-demo-theme') === 'dark'; } catch { return false; } }
  private apply(): void {
    if (!this.browser) return;
    document.documentElement.dataset['theme'] = this.dark() ? 'dark' : 'light';
    try { localStorage.setItem('camins-demo-theme', this.dark() ? 'dark' : 'light'); } catch { /* Theme still works for this session. */ }
  }
}
