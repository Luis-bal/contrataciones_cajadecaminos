import { PROCESS_4505 } from '../4505/process-4505';
import { PROCESS_0181 } from '../0181/process-0181';
import type { ProcessStep } from './process-step.model';

export type AreaId = 'unidad-solicitante' | 'jefe-medico' | 'adm-financiero' | 'presupuesto' | 'planificacion' | 'contrataciones' | 'recepcion-pagos' | 'contabilidad';
export type UserRole = 'solicitante' | 'jefe-medico' | 'adm-financiero' | 'presupuesto' | 'planificacion' | 'contrataciones' | 'recepcion' | 'contabilidad' | 'superadmin';
export type RequestStatus = 'En curso' | 'Observado' | 'Completado';
export interface DemoUser { username: string; name: string; role: UserRole; area: AreaId | 'global'; department?: string; title: string; initials: string; }
export interface WorkflowNote { id: string; author: string; area: string; message: string; createdAt: string; kind: 'observacion' | 'movimiento' | 'sistema'; }
export interface WorkflowHistoryEntry { id: string; fromStep: number; toStep: number; action: string; details?: string | null; createdAt: string; actor: string; actorArea?: string; }
export interface StoredDocument { id: number; name: string; type: string; size: number; uploadedBy?: string; validationCode?: string | null; validatedAt?: string | null; validatedBy?: string | null; validationNote?: string | null; }
export interface RequestApproval { code: string; approvedAt: string; approver: string; note?: string | null; }
export interface StageApproval { stage: 'presupuesto' | 'planificacion'; stageTitle: string; approver: string; approverTitle: string; approvedAt: string; code: string; }
export interface ProcurementRequest { id: string; databaseId?: number; createdAt: string; subject: string; description?: string; modality: 'D.S. 4505' | 'D.S. 0181'; requester: string; requesterArea: string; requesterName?: string; currentStep: number; status: RequestStatus; documents: (string | StoredDocument)[]; notes: WorkflowNote[]; history?: WorkflowHistoryEntry[]; approval?: RequestApproval | null; stageApprovals?: StageApproval[]; }
export interface InboxNotice { id: string; recipient: string; requestId: string; title: string; message: string; createdAt: string; read: boolean; }
export type { ProcessStep } from './process-step.model';

export const DEMO_USERS: DemoUser[] = [
  { username: 'solicitante', name: 'María Quispe', role: 'solicitante', area: 'unidad-solicitante', department: 'Área Médica', title: 'Unidad Solicitante · Área Médica', initials: 'MQ' },
  { username: 'jefemedico', name: 'Dr. Carlos Rojas', role: 'jefe-medico', area: 'jefe-medico', title: 'Jefatura Médica', initials: 'CR' },
  { username: 'financiero', name: 'Ana Flores', role: 'adm-financiero', area: 'adm-financiero', title: 'Administración Financiera', initials: 'AF' },
  { username: 'presupuesto', name: 'Luis Vargas', role: 'presupuesto', area: 'presupuesto', title: 'Presupuesto', initials: 'LV' },
  { username: 'planificacion', name: 'Rosa Mendoza', role: 'planificacion', area: 'planificacion', title: 'Planificación', initials: 'RM' },
  { username: 'contrataciones', name: 'Javier Salas', role: 'contrataciones', area: 'contrataciones', title: 'Unidad de Contrataciones', initials: 'JS' },
  { username: 'recepcion', name: 'Elena Choque', role: 'recepcion', area: 'recepcion-pagos', title: 'Comisión de Recepción', initials: 'EC' },
  { username: 'contabilidad', name: 'Pedro Lima', role: 'contabilidad', area: 'contabilidad', title: 'Contabilidad', initials: 'PL' },
  { username: 'admin', name: 'Super Administrador', role: 'superadmin', area: 'global', title: 'Acceso global · Demostración', initials: 'SA' },
];

export const PROCESS_4505_STEPS = PROCESS_4505;
export const PROCESS_0181_STEPS = PROCESS_0181;

export function getProcess(modality: ProcurementRequest['modality']): ProcessStep[] {
  return modality === 'D.S. 4505' ? PROCESS_4505_STEPS : PROCESS_0181_STEPS;
}

export function canViewRequest(user: DemoUser, request: ProcurementRequest): boolean {
  if (user.role === 'superadmin') return true;
  if (user.role === 'solicitante') return request.requester === user.username;
  const stage = getProcess(request.modality)[request.currentStep];
  return stage?.id === user.area;
}

export function canEditRequest(user: DemoUser, request: ProcurementRequest): boolean {
  if (request.status === 'Completado') return false;
  if (user.role === 'superadmin') return true;
  if (user.role === 'solicitante') return request.requester === user.username && getProcess(request.modality)[request.currentStep]?.id === 'unidad-solicitante';
  return getProcess(request.modality)[request.currentStep]?.id === user.area;
}

export function initialRequestData(): ProcurementRequest[] {
  const now = new Date().toLocaleDateString('es-BO', { day: '2-digit', month: 'short', year: 'numeric' });
  return [
    { id: 'CC-2026-0241', createdAt: now, subject: 'Reactivos para laboratorio clínico', modality: 'D.S. 0181', requester: 'solicitante', requesterArea: 'Área Médica', currentStep: 5, status: 'En curso', documents: ['Nota de solicitud.pdf', 'Especificaciones técnicas.pdf', 'Certificación presupuestaria.pdf'], notes: [] },
    { id: 'CC-2026-0238', createdAt: now, subject: 'Servicio de mantenimiento de ambulancias', modality: 'D.S. 4505', requester: 'solicitante', requesterArea: 'Área Médica', currentStep: 0, status: 'Observado', documents: ['Nota de solicitud.pdf', 'Términos de referencia.pdf'], notes: [{ id: 'n1', author: 'Javier Salas', area: 'Contrataciones', message: 'Completar la ficha técnica y adjuntar la certificación presupuestaria firmada.', createdAt: now, kind: 'observacion' }] },
    { id: 'CC-2026-0235', createdAt: now, subject: 'Material de curación para centros médicos', modality: 'D.S. 0181', requester: 'solicitante', requesterArea: 'Área Médica', currentStep: 6, status: 'En curso', documents: ['Nota de solicitud.pdf', 'Propuesta del proveedor.pdf'], notes: [] },
    { id: 'CC-2026-0232', createdAt: now, subject: 'Equipos de protección personal', modality: 'D.S. 4505', requester: 'otro-solicitante', requesterArea: 'Administración', currentStep: 3, status: 'En curso', documents: ['Nota de solicitud.pdf', 'Formulario de requerimiento.pdf'], notes: [] },
    { id: 'CC-2026-0229', createdAt: now, subject: 'Insumos de impresión para oficinas', modality: 'D.S. 0181', requester: 'otro-solicitante', requesterArea: 'Administración', currentStep: 5, status: 'En curso', documents: ['Acta de adjudicación.pdf', 'Orden de compra.pdf'], notes: [] },
    { id: 'CC-2026-0224', createdAt: now, subject: 'Servicio de limpieza de oficinas', modality: 'D.S. 0181', requester: 'otro-solicitante', requesterArea: 'Administración', currentStep: 7, status: 'Completado', documents: ['Contrato.pdf', 'Acta de recepción.pdf', 'Factura.pdf'], notes: [] },
    { id: 'CC-2026-0242', createdAt: now, subject: 'Mantenimiento preventivo de equipos médicos', modality: 'D.S. 0181', requester: 'otro-solicitante', requesterArea: 'Área Médica', currentStep: 1, status: 'En curso', documents: ['Solicitud de mantenimiento.pdf', 'Informe técnico.pdf'], notes: [] },
    { id: 'CC-2026-0243', createdAt: now, subject: 'Repuestos para parque automotor', modality: 'D.S. 4505', requester: 'otro-solicitante', requesterArea: 'Administración', currentStep: 2, status: 'En curso', documents: ['Resumen del proceso.pdf', 'Aprobación financiera.pdf'], notes: [] },
    { id: 'CC-2026-0244', createdAt: now, subject: 'Papelería y material de escritorio', modality: 'D.S. 0181', requester: 'otro-solicitante', requesterArea: 'Administración', currentStep: 4, status: 'En curso', documents: ['Certificación presupuestaria.pdf'], notes: [] },
    { id: 'CC-2026-0245', createdAt: now, subject: 'Reparación de mobiliario clínico', modality: 'D.S. 4505', requester: 'otro-solicitante', requesterArea: 'Área Médica', currentStep: 7, status: 'En curso', documents: ['Acta de recepción.pdf', 'Factura.pdf'], notes: [] },
  ];
}
