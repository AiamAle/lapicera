import { Component, OnInit, inject, signal } from '@angular/core';
import { ReactiveFormsModule, FormBuilder, Validators } from '@angular/forms';
import {
  IonBadge,
  IonButton,
  IonContent,
  IonHeader,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonSelect,
  IonSelectOption,
  IonText,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { Users } from '../../services/users';
import { Auth } from '../../core/auth';
import { UserRole, Worker, WorkerPayload } from '../../models/user';

@Component({
  selector: 'app-trabajadores',
  imports: [
    ReactiveFormsModule,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonList,
    IonItem,
    IonLabel,
    IonBadge,
    IonButton,
    IonInput,
    IonSelect,
    IonSelectOption,
    IonText,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './trabajadores.html',
  styleUrl: './trabajadores.scss',
})
export class Trabajadores implements OnInit {
  private fb = inject(FormBuilder);
  private usersApi = inject(Users);
  public auth = inject(Auth);

  readonly workers = signal<Worker[]>([]);
  readonly editingId = signal<number | null>(null);
  readonly saving = signal(false);
  readonly errorMessage = signal<string | null>(null);

  readonly form = this.fb.group({
    name: ['', Validators.required],
    username: ['', Validators.required],
    password: [''],
    role: ['cajero' as UserRole, Validators.required],
  });

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.usersApi.list().subscribe((w) => this.workers.set(w));
  }

  selectWorker(worker: Worker): void {
    this.editingId.set(worker.id);
    this.errorMessage.set(null);
    this.form.setValue({
      name: worker.name,
      username: worker.username,
      password: '',
      role: worker.role,
    });
  }

  newWorker(): void {
    this.editingId.set(null);
    this.errorMessage.set(null);
    this.form.reset({ name: '', username: '', password: '', role: 'cajero' });
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const raw = this.form.getRawValue();
    const id = this.editingId();

    if (!id && !raw.password) {
      this.errorMessage.set('La contraseña es obligatoria para un trabajador nuevo.');
      return;
    }

    // El formulario ya pasó form.invalid arriba, así que name/username/role
    // no son null en la práctica — el "!" solo se lo confirma a TypeScript
    // (mismo patrón que en productos.ts).
    const payload: WorkerPayload = {
      name: raw.name!,
      username: raw.username!,
      role: raw.role!,
      ...(raw.password ? { password: raw.password } : {}),
    };

    this.saving.set(true);
    this.errorMessage.set(null);

    const request = id ? this.usersApi.update(id, payload) : this.usersApi.create(payload);

    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.load();
        this.newWorker();
      },
      error: (err) => {
        this.saving.set(false);
        this.errorMessage.set(
          err.error?.errors
            ? Object.values(err.error.errors).flat().join(' ')
            : 'No se pudo guardar el trabajador.',
        );
      },
    });
  }

  /** Activar/desactivar directo desde la lista, sin pasar por el formulario. */
  toggleActive(worker: Worker): void {
    if (worker.active) {
      this.usersApi.deactivate(worker.id).subscribe(() => this.load());
    } else {
      this.usersApi.update(worker.id, { active: true }).subscribe(() => this.load());
    }
  }
}
