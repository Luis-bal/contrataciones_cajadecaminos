import { AreaId } from '../motor/workflow.models';
import { AreaModule } from './area-module.model';
import { UNIDAD_SOLICITANTE_MODULE } from './unidad-solicitante/unidad-solicitante.module';
import { JEFE_MEDICO_MODULE } from './jefe-medico/jefe-medico.module';
import { OFICINAS_GESTION_MODULES } from './oficinas-gestion/oficinas-gestion.module';
import { CONTRATACIONES_MODULE } from './contrataciones/contrataciones.module';

const modules: AreaModule[] = [UNIDAD_SOLICITANTE_MODULE, JEFE_MEDICO_MODULE, ...OFICINAS_GESTION_MODULES, CONTRATACIONES_MODULE];
export function areaModule(area: AreaId): AreaModule | undefined { return modules.find(module => module.area === area); }
