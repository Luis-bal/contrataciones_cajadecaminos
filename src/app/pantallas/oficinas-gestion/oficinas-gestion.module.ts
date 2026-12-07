import { AreaModule } from '../area-module.model';
export const OFICINAS_GESTION_MODULES: AreaModule[] = [
  { area: 'adm-financiero', screenName: 'Resumen y aprobación financiera', actionLabel: 'Aprobar y derivar', reviewPrompt: 'Completa el resumen del proceso y registra la aprobación financiera.', color: 'blue' },
  { area: 'presupuesto', screenName: 'Control presupuestario', actionLabel: 'Certificar y derivar', reviewPrompt: 'Completa el bloque de certificación del Formulario de Requerimiento y adjunta el Certificado Presupuestario firmado.', color: 'orange' },
  { area: 'planificacion', screenName: 'Validación de planificación', actionLabel: 'Validar PAC y derivar', reviewPrompt: 'Valida el Formulario PAC 01 cuando el monto supere Bs. 20.000,00 y adjunta la constancia de revisión del POA.', color: 'blue' },
];
