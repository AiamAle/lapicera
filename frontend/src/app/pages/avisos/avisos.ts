import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Notices } from '../../services/notices';
import { Notice, NoticeType, noticeTypeLabel } from '../../models/notice';
import { Auth } from '../../core/auth';

type TypeFilter = 'todos' | NoticeType;

@Component({
  selector: 'app-avisos',
  imports: [FormsModule, DatePipe],
  templateUrl: './avisos.html',
  styleUrl: './avisos.scss',
})
export class Avisos implements OnInit {
  private notices = inject(Notices);
  protected auth = inject(Auth);

  readonly type = signal<NoticeType>('observacion');
  readonly message = signal('');
  readonly sending = signal(false);
  readonly sent = signal(false);
  readonly errorMessage = signal<string | null>(null);

  readonly list = signal<Notice[]>([]);
  readonly loading = signal(true);
  readonly filterType = signal<TypeFilter>('todos');

  readonly filtered = computed(() => {
    const filter = this.filterType();
    return filter === 'todos' ? this.list() : this.list().filter((n) => n.type === filter);
  });

  /** El backend ya filtra por rol: un cajero solo recibe los "aviso_admin". */
  readonly placeholder = computed(() => {
    const examples: Record<NoticeType, string> = {
      observacion: 'Ej. Se vio a una persona sospechosa merodeando afuera / hubo un problema con el carácter de un cliente…',
      producto_solicitado: 'Ej. Un cliente pidió cuadernos profesionales marca X que no manejamos…',
      aviso_admin: 'Ej. Por favor limpien el mostrador antes de cerrar…',
    };
    return examples[this.type()];
  });

  ngOnInit(): void {
    // El admin solo puede dejar avisos para los trabajadores desde aquí —
    // observación/producto solicitado son cosas que reporta un cajero.
    if (this.auth.isAdmin()) {
      this.type.set('aviso_admin');
    }
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.notices.list().subscribe((list) => {
      this.list.set(list);
      this.loading.set(false);
    });
  }

  send(): void {
    const message = this.message().trim();
    if (!message) return;

    this.sending.set(true);
    this.sent.set(false);
    this.errorMessage.set(null);

    this.notices.create({ type: this.type(), message }).subscribe({
      next: () => {
        this.sending.set(false);
        this.sent.set(true);
        this.message.set('');
        if (this.auth.isAdmin()) this.load();
      },
      error: () => {
        this.sending.set(false);
        this.errorMessage.set('No se pudo enviar el aviso. Intenta de nuevo.');
      },
    });
  }

  remove(id: number): void {
    this.notices.remove(id).subscribe(() => this.load());
  }

  protected readonly typeLabel = noticeTypeLabel;
}
