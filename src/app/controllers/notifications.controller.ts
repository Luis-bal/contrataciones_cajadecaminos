import { Injectable, inject, signal } from '@angular/core';
import { ApiService } from './api.service';
import { InboxNotice } from '../motor/workflow.models';

@Injectable({providedIn:'root'})
export class NotificationsController{
  private readonly api=inject(ApiService);notices=signal<InboxNotice[]>([]);unreadCount=signal(0);
  async load(){const r=await this.api.get<{notifications:Record<string,any>[]}>('/notifications');const items=r.notifications.map(n=>({id:String(n['id']),recipient:'',requestId:String(n['request_code']),title:n['title'],message:n['message'],createdAt:new Date(n['created_at']).toLocaleString('es-BO'),read:Boolean(Number(n['is_read']))}));this.notices.set(items);this.unreadCount.set(items.filter(n=>!n.read).length);}
  forUser(_username:string){return this.notices();}
  async markRead(id:string){await this.api.patch(`/notifications/${id}/read`);this.notices.update(items=>items.map(n=>n.id===id?{...n,read:true}:n));this.unreadCount.set(this.notices().filter(n=>!n.read).length);}
}
