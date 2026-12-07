import { Injectable, PLATFORM_ID, inject } from '@angular/core';
import { isPlatformBrowser } from '@angular/common';

const DB_NAME = 'camins-demo-documentos-v1';
const STORE_NAME = 'expedientes';

@Injectable({ providedIn: 'root' })
export class DocumentVaultController {
  private readonly browser = isPlatformBrowser(inject(PLATFORM_ID));

  async save(requestId: string, files: File[]): Promise<void> {
    if (!files.length) return;
    const database = await this.open();
    await new Promise<void>((resolve, reject) => {
      const transaction = database.transaction(STORE_NAME, 'readwrite');
      for (const file of files) transaction.objectStore(STORE_NAME).put({ id: `${requestId}/${file.name}`, requestId, name: file.name, type: file.type, size: file.size, blob: file });
      transaction.oncomplete = () => resolve();
      transaction.onerror = () => reject(transaction.error ?? new Error('No se pudo guardar la carpeta.'));
    });
    database.close();
  }

  async download(requestId: string, name: string): Promise<void> {
    const database = await this.open();
    const record = await new Promise<{ blob: Blob; name: string } | undefined>((resolve, reject) => {
      const request = database.transaction(STORE_NAME, 'readonly').objectStore(STORE_NAME).get(`${requestId}/${name}`);
      request.onsuccess = () => resolve(request.result as { blob: Blob; name: string } | undefined);
      request.onerror = () => reject(request.error);
    });
    database.close();
    if (!record) throw new Error('Este documento de muestra no tiene un archivo guardado.');
    const url = URL.createObjectURL(record.blob);
    const link = document.createElement('a'); link.href = url; link.download = record.name; link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  private open(): Promise<IDBDatabase> {
    if (!this.browser || !globalThis.indexedDB) return Promise.reject(new Error('El almacenamiento de documentos no está disponible en este navegador.'));
    return new Promise((resolve, reject) => {
      const request = indexedDB.open(DB_NAME, 1);
      request.onupgradeneeded = () => request.result.createObjectStore(STORE_NAME, { keyPath: 'id' });
      request.onsuccess = () => resolve(request.result);
      request.onerror = () => reject(request.error ?? new Error('No se pudo abrir el almacenamiento de documentos.'));
    });
  }
}
