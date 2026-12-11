/** 'aviso_admin' solo lo puede crear un admin — es un aviso para todos (ej. "limpiar el mostrador"). */
export type NoticeType = 'observacion' | 'producto_solicitado' | 'aviso_admin';

export interface Notice {
  id: number;
  type: NoticeType;
  message: string;
  created_at: string;
  creator?: { id: number; name: string };
}

/** Lo que se manda al reportar un aviso — el autor lo pone el backend del token. */
export interface NoticePayload {
  type: NoticeType;
  message: string;
}

/** Única función que traduce el tipo — la usan Avisos y las notificaciones del Shell. */
export function noticeTypeLabel(type: NoticeType): string {
  return {
    observacion: 'Observación',
    producto_solicitado: 'Producto solicitado',
    aviso_admin: 'Aviso para trabajadores',
  }[type];
}
