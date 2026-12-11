/**
 * URL base de la API del backend Laravel (todo importa API_URL desde aquí).
 *
 * Para probar en el celular con las APPs publicadas en Firebase: la URL
 * pública de ngrok que apunta al backend, con /api al final. Para trabajar
 * solo en la computadora: 'http://localhost:8000/api'. Después de cambiarla
 * hay que volver a compilar y publicar (npm run build y firebase deploy).
 */
export const API_URL = 'https://reenact-icy-uncharted.ngrok-free.dev/api';

/**
 * Dónde está publicada la APP del cliente (frontend-cliente/): la liga de cada
 * negocio en «Mi negocio» es CLIENT_APP_URL/n/<id>. Con Firebase es la
 * dirección .web.app del proyecto de la APP del cliente, sin "/" al final.
 */
export const CLIENT_APP_URL = 'https://lapiceracliente.web.app';
