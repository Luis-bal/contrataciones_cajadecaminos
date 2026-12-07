import { PROCESS_4505 } from '../4505/process-4505';
import { ProcessStep } from '../motor/process-step.model';

export const PROCESS_0181: ProcessStep[] = PROCESS_4505.map(step => {
  if (step.id === 'unidad-solicitante') return { ...step, description: 'Prepara la nota de inicio, justifica la salida del Catálogo Electrónico cuando corresponda, y adjunta requerimiento y especificaciones.', documents: ['Nota de Solicitud de Inicio · D.S. 0181', 'Informe de Justificación D.S. 4505 → D.S. 0181', 'Formulario de Requerimiento · Unidad Solicitante y verificación de Almacenes/Activos si aplica', 'Especificaciones Técnicas', 'Cotizaciones / proformas según cuantía'] };
  if (step.id === 'contrataciones') return {
    id: 'contrataciones', title: 'Contrataciones · D.S. 0181', shortTitle: 'Contrataciones',
    description: 'Evalúa las cotizaciones, incorpora la declaración jurada del proveedor adjudicado y formaliza la compra.',
    documents: ['Cotizaciones y evaluación comparativa', 'Declaración jurada del proveedor · D.S. 4453', 'Contrato / orden de compra'],
  };
  return { ...step };
});
