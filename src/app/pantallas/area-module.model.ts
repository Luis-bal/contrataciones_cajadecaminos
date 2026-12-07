import { AreaId } from '../motor/workflow.models';

export interface AreaModule { area: AreaId; screenName: string; actionLabel: string; reviewPrompt: string; color: 'blue' | 'orange'; }
