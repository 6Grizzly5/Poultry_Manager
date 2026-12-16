import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

// host: true → le serveur écoute sur tout le réseau local : le front s'ouvre depuis un téléphone
// (http://ADRESSE_IP_DU_PC:5173). Vite affiche cette adresse dans « Network » au démarrage.
export default defineConfig({
  plugins: [react()],
  server: { host: true, port: 5173, strictPort: true },
  preview: { host: true, port: 5173, strictPort: true },
});
