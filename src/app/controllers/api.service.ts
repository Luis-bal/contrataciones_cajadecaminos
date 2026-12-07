import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Observable, firstValueFrom } from 'rxjs';

@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);
  private readonly options = { withCredentials: true };
  private apiBasePromise: Promise<string> | null = null;

  private apiBase(): Promise<string> {
    if (!this.apiBasePromise) {
      const pending = this.findApiBase();
      this.apiBasePromise = pending;
      void pending.catch(() => {
        if (this.apiBasePromise === pending) this.apiBasePromise = null;
      });
    }
    return this.apiBasePromise;
  }

  private async findApiBase(): Promise<string> {
    const origins: string[] = [];
    if (typeof window === 'undefined') {
      origins.push('http://localhost', 'http://localhost:8080');
    } else {
      const location = window.location;
      const host = location.protocol + '//' + location.hostname;
      if (location.port && location.port !== '4200') origins.push(location.origin);
      origins.push(host, host + ':8080');
    }

    for (const origin of [...new Set(origins)]) {
      try {
        const health = await firstValueFrom(
          this.http.get<{ ok?: boolean; database?: string }>(
            origin + '/backend/v2/api/health',
            this.options,
          ),
        );
        if (health.ok === true && health.database === 'connected') {
          return origin + '/backend/v2/api';
        }
      } catch {
        // Prueba el siguiente puerto local configurado.
      }
    }
    throw new Error(
      'No se encontró el backend conectado. Inicia Apache y MySQL; se revisaron los puertos 80 y 8080.',
    );
  }

  async get<T>(path: string): Promise<T> {
    const api = await this.apiBase();
    return firstValueFrom(this.http.get<T>(api + path, this.options));
  }

  async post<T>(path: string, body: unknown): Promise<T> {
    const api = await this.apiBase();
    return firstValueFrom(this.http.post<T>(api + path, body, this.options));
  }

  async patch<T>(path: string, body: unknown = {}): Promise<T> {
    const api = await this.apiBase();
    return firstValueFrom(this.http.patch<T>(api + path, body, this.options));
  }

  async upload<T>(path: string, files: File[]): Promise<T> {
    const api = await this.apiBase();
    const data = new FormData();
    files.forEach(file => data.append('files[]', file, file.name));
    return firstValueFrom(this.http.post<T>(api + path, data, this.options));
  }

  async uploadCorrections<T>(
    path: string,
    replacements: Array<{ documentId: number; file: File }>,
    additionalFiles: File[],
  ): Promise<T> {
    const api = await this.apiBase();
    const data = new FormData();
    replacements.forEach(item =>
      data.append('replacement_files[' + item.documentId + ']', item.file, item.file.name),
    );
    additionalFiles.forEach(file => data.append('additional_files[]', file, file.name));
    return firstValueFrom(this.http.post<T>(api + path, data, this.options));
  }

  private async blobResponse(request: Observable<Blob>): Promise<Blob> {
    try {
      return await firstValueFrom(request);
    } catch (error) {
      if (error instanceof HttpErrorResponse && error.error instanceof Blob) {
        const raw = await error.error.text();
        let message = '';
        try {
          message = String(JSON.parse(raw)?.error ?? '');
        } catch {}
        const fallback = raw.trim();
        const isHtml = fallback.startsWith('<!doctype') || fallback.startsWith('<html');
        const fallbackMessage =
          isHtml && error.status === 403
            ? 'El servidor bloqueó el acceso al documento (HTTP 403) y no envió el motivo.'
            : isHtml
              ? 'El servidor respondió HTTP ' + error.status + ' sin detalle legible.'
              : fallback || 'PHP respondió HTTP ' + error.status + '.';
        throw new Error(message || fallbackMessage);
      }
      throw error;
    }
  }

  async documentBlob(id: number): Promise<Blob> {
    const api = await this.apiBase();
    return this.blobResponse(
      this.http.get(api + '/documents/' + id + '/preview', {
        withCredentials: true,
        responseType: 'blob',
      }),
    );
  }

  async download(id: number, filename: string): Promise<void> {
    const api = await this.apiBase();
    const blob = await this.blobResponse(
      this.http.get(api + '/documents/' + id + '/download', {
        withCredentials: true,
        responseType: 'blob',
      }),
    );
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  async downloadOriginal(id: number, filename: string): Promise<void> {
    return this.download(id, filename);
  }

  async downloadArchive(id: number, filename: string): Promise<void> {
    const api = await this.apiBase();
    const blob = await this.blobResponse(
      this.http.get(api + '/requests/' + id + '/archive', {
        withCredentials: true,
        responseType: 'blob',
      }),
    );
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
}
