import type { AreaId } from './workflow.models';

export interface ProcessStep { id: AreaId; title: string; shortTitle: string; description: string; documents: string[]; }
