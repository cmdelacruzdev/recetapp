import { Component, signal, afterNextRender, OnDestroy, inject, PLATFORM_ID } from '@angular/core';
import { isPlatformBrowser } from '@angular/common';
import { RouterOutlet } from '@angular/router';
import { ToastComponent } from './components/toast/toast';
import { ConfirmDialogComponent } from './components/confirm-dialog/confirm-dialog';
import { UpdateService } from './core/services/update.service';
import { PwaInstallService } from './core/services/pwa-install.service';
import { APP_VERSION } from './core/config/version.config';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [RouterOutlet, ToastComponent, ConfirmDialogComponent],
  templateUrl: './app.html',
  styleUrl: './app.scss',
})
export class App implements OnDestroy {
  protected readonly title = signal('recetapp');
  isMobile = signal(true);
  isOnline = signal(true);
  private resizeObserver: ResizeObserver | null = null;
  public pwaInstallService = inject(PwaInstallService);
  public readonly updateService = inject(UpdateService);
  private readonly platformId = inject(PLATFORM_ID);

  private readonly onOnline = () => this.isOnline.set(true);
  private readonly onOffline = () => this.isOnline.set(false);

  constructor() {
    if (isPlatformBrowser(this.platformId)) {
      this.isOnline.set(window.navigator.onLine !== false);
      window.addEventListener('online', this.onOnline);
      window.addEventListener('offline', this.onOffline);
    }

    afterNextRender(() => {
      console.info(`RecetAPP ${APP_VERSION}`);

      this.applyStandaloneClass();

      if (typeof window.matchMedia === 'function') {
        const mq = window.matchMedia('(max-width: 767.98px)');
        this.isMobile.set(mq.matches);

        const handler = () => this.isMobile.set(mq.matches);
        mq.addEventListener('change', handler);
      }

      if (typeof ResizeObserver !== 'undefined') {
        this.resizeObserver = new ResizeObserver(() => {
          this.isMobile.set(window.innerWidth < 768);
        });
        this.resizeObserver.observe(document.body);
      }
    });
  }

  private applyStandaloneClass() {
    const isStandalone =
      (typeof window.matchMedia === 'function' &&
        window.matchMedia('(display-mode: standalone)').matches) ||
      (window.navigator as any).standalone === true;
    document.body.classList.toggle('pwa-standalone', isStandalone);
  }

  ngOnDestroy() {
    this.resizeObserver?.disconnect();
    if (isPlatformBrowser(this.platformId)) {
      window.removeEventListener('online', this.onOnline);
      window.removeEventListener('offline', this.onOffline);
    }
  }
}
