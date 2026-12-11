# Lapicera — APP del cliente (Ionic + Angular)

La APP que usan los **clientes** de cada papelería (fase 5, requerimientos
B1–B3). Es un proyecto aparte de `frontend/` y `frontend-ionic/` (esas dos
son para el dueño y los empleados), pero usa el mismo backend.

- **Catálogo** (`/catalogo`): el cliente busca su papelería por nombre.
- **La liga de cada papelería** (`/n/<id>`, ej. `http://localhost:8200/n/1`):
  la APP ya con el nombre, el logo y el color de ese negocio, para
  **iniciar sesión** (teléfono o correo + contraseña) o **crear cuenta**.
  El dueño encuentra esta liga en «Mi negocio» para compartirla.
- **Inicio**: sus próximas citas con su estado (por confirmar, confirmada…),
  el horario de hoy, la dirección y el teléfono, y el botón para instalar
  la APP en el celular.
- **Agendar**: servicio → quién lo atiende (o «Cualquiera») → día → un
  horario libre. Los horarios los calcula la nube con el horario de
  atención, la duración del servicio y las citas ya apartadas; la cita
  llega como pendiente a la Agenda del negocio, que la confirma.
- **Mi membresía**: plan, descuento, vigencia y estado; si no tiene, los
  planes de la papelería; su saldo de cliente frecuente, lo que lleva
  ahorrado y su historial de visitas (compras y citas atendidas).

## Instalar y correr

```
npm install
npm start          # → http://localhost:8200
```

Necesita el backend corriendo en `http://localhost:8000` con
`php artisan migrate` ya aplicado (agrega correo y contraseña a los
clientes).

## ¿Con qué cuenta entro?

- **Cliente nuevo**: en la liga de la papelería, «Crear cuenta» con nombre,
  teléfono (10 dígitos), correo opcional y contraseña.
- **Cliente que ya estaba dado de alta en el mostrador** (con su membresía,
  sus compras…): el dueño le pone una contraseña en «Clientes» (campo
  «Contraseña para la APP»). Después entra con su teléfono y esa contraseña.
  Por seguridad, «Crear cuenta» no deja adueñarse de un cliente que ya
  existe con solo saber su teléfono.

Una sesión es un cliente dentro de **una** papelería: solo ve lo de ahí. El
token no sirve para nada del lado del personal (y al revés).

## Notificaciones (fase 6)

En «Inicio» aparece **Activar notificaciones**. Con eso le llega un aviso
al celular, aunque la APP esté cerrada, cuando la papelería confirma o
cancela su cita, un día antes de la cita y cuando manda una promoción. Al
tocarlo se abre la APP en Inicio. Son las notificaciones del navegador
(Web Push), no hace falta app de tienda:

- **Android:** desde Chrome, instalada o no.
- **iPhone:** iOS 16.4 o más, y solo con la APP agregada a la pantalla de
  inicio (Compartir → «Agregar a inicio») y abierta desde ese ícono; ahí se
  toca «Activar notificaciones».
- Necesitan **HTTPS** (en la compu, `localhost` también sirve) y el **build
  de producción**: con `npm start` el service worker está apagado. Para
  probarlas en la compu:
  ```
  npm run build
  npx serve -s dist/frontend-cliente/browser -l 8200
  ```
- El backend necesita sus llaves VAPID (`php artisan webpush:keys`, ver
  `backend/README.md`) y salida a internet para llegar a Google y Apple.
- Para probarlas en un celular real, publica la APP con HTTPS (por ejemplo
  Firebase Hosting, igual que `frontend-ionic/`) y el backend también con
  HTTPS, y pon esa URL en `src/app/core/config.ts`.

Las promociones también se ven en Inicio aunque no se activen los avisos.

## Instalable como PWA

Igual que `frontend-ionic/`: `npm run build` genera el service worker y el
manifest en `dist/frontend-cliente/browser/`. Publicada con HTTPS, Android
ofrece instalarla (la APP muestra el botón «Instalar» en Inicio) y en iPhone
se agrega desde Compartir → «Agregar a inicio». La APP instalada abre
directo en la última papelería en la que entró el cliente.

Para probarla desde un celular en la misma red, mismos pasos que en
`frontend-ionic/README.md` (`npm start -- --host 0.0.0.0` y la IP de la
compu en `src/app/core/config.ts`).
