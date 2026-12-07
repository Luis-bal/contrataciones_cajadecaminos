import type { AreaId, UserRole } from '../motor/workflow.models';

export const ROLE_AREAS: Record<UserRole, AreaId | 'global'> = {
  solicitante: 'unidad-solicitante',
  'jefe-medico': 'jefe-medico',
  'adm-financiero': 'adm-financiero',
  presupuesto: 'presupuesto',
  planificacion: 'planificacion',
  contrataciones: 'contrataciones',
  recepcion: 'recepcion-pagos',
  contabilidad: 'contabilidad',
  superadmin: 'global',
};

const roles = new Set<UserRole>(Object.keys(ROLE_AREAS) as UserRole[]);
export function resolveRole(value: string | undefined): UserRole {
  return value && roles.has(value as UserRole) ? value as UserRole : 'solicitante';
}

export function areaForRole(role: UserRole, providedArea: string | undefined): AreaId | 'global' {
  const expected = ROLE_AREAS[role];
  return providedArea === expected ? expected : role === 'solicitante' ? 'unidad-solicitante' : expected;
}
