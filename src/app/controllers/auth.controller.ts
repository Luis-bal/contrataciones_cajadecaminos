import { Injectable, PLATFORM_ID, inject, signal } from '@angular/core';
import { isPlatformBrowser } from '@angular/common';
import { ApiService } from './api.service';
import { DemoUser } from '../motor/workflow.models';
import { areaForRole, resolveRole } from '../auth/role-access';

@Injectable({ providedIn: 'root' })
export class AuthController {
  private readonly browser = isPlatformBrowser(inject(PLATFORM_ID));
  private readonly api = inject(ApiService);
  readonly profiles = signal<DemoUser[]>([]);
  currentUser = signal<DemoUser | null>(null);
  loading = signal(false);
  error = signal('');

  async restoreSession(): Promise<void> {
    if (!this.browser) return;
    await this.loadProfiles();
    try {
      const response = await this.api.get<{ user: Record<string, string> }>('/me');
      this.currentUser.set(this.mapUser(response.user));
    } catch {
      this.currentUser.set(null);
    }
  }

  async loadProfiles(): Promise<void> {
    this.error.set('');
    try {
      const response = await this.api.get<{ users: Record<string, string>[] }>('/profiles');
      const stageOrder: Record<string, number> = {
        solicitante: 0,
        'jefe-medico': 1,
        'adm-financiero': 2,
        presupuesto: 3,
        planificacion: 4,
        contrataciones: 5,
        superadmin: 8,
      };
      this.profiles.set(response.users.map(user => this.mapUser(user)).sort((a, b) =>
        (stageOrder[a.role] ?? 99) - (stageOrder[b.role] ?? 99) || a.name.localeCompare(b.name, 'es'),
      ));
    } catch {
      this.error.set('No se pudo conectar con la base de datos. Revisa Apache y MySQL.');
    }
  }

  async selectProfile(username: string): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try {
      const response = await this.api.post<{ user: Record<string, string> }>('/select-profile', { username });
      this.currentUser.set(this.mapUser(response.user));
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'No se pudo abrir ese perfil.');
    } finally {
      this.loading.set(false);
    }
  }

  async signOut(): Promise<void> {
    try { await this.api.post('/logout', {}); } finally { this.currentUser.set(null); }
    await this.loadProfiles();
  }

  private mapUser(row: Record<string, string>): DemoUser {
    const name = row['name'] ?? 'Usuario';
    const role = resolveRole(row['role']);
    const area = areaForRole(role, row['area']);
    const department = row['department'] || 'Unidad Solicitante';
    const title = role === 'solicitante' ? `Solicitante · ${department}` : row['area'] ?? 'Unidad Solicitante';
    return { username: row['username'], name, role, area, department, title,
      initials: role === 'superadmin' ? 'A' : name.split(/\s+/).slice(0, 2).map(part => part[0]).join('').toUpperCase() };
  }
}
