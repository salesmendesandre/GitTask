# GitTask - Roadmap de Desarrollo

Este documento traduce el plan general (`GitTask_Plan_Desarrollo.md`) en tareas técnicas accionables divididas en Sprints.

## 🛠 Sprint 0: Setup y Arquitectura Base
**Objetivo:** Tener la aplicación Electron básica funcionando y estructurada.
- [x] Inicializar proyecto con `electron-vite` (Recomendado: Vue + TypeScript para la UI).
- [x] Instalar dependencias principales: `axios` (API Moodle), `simple-git` (Clonado), `chart.js` o `recharts` (Gráficos), `electron-updater` (Updates).
- [x] Configurar estructura de carpetas:
  - `electron/` (Proceso Node.js / Electron Main y Preload)
  - `src/` (UI en Vue.js)
  - `electron/preload.ts` (Context Bridge para comunicación segura Main <-> Renderer)
- [x] Configurar TailwindCSS / UI Library (p. ej. shadcn-vue o PrimeVue) para la interfaz.
- [x] Crear estructura base de servicios en el proceso Main (`moodleService`, `gitService`, `analyzerService`).

## 🔐 Sprint 1: Moodle Login y Listado de Cursos
**Fases asociadas:** Fase 1 y Fase 2
- [x] **Main:** Crear función para capturar token de Moodle (abrir ventana de login de Moodle, iterceptar respuesta de autenticación).
- [x] **Renderer:** Crear pantalla de "Conectar a Moodle" (Input de URL del campus y botón Login).
- [x] **Main:** Implementar llamada a API Moodle: `core_enrol_get_users_courses`.
- [x] **Renderer:** Crear pantalla de Listado de Cursos usando tarjetas.
- [x] **Main <-> Renderer:** Exponer métodos de Moodle a través del preload script.

## 📚 Sprint 2: Tareas y Entregas
**Fases asociadas:** Fase 3 y Fase 4
- [x] **Main:** Implementar llamada a `mod_assign_get_assignments` usando el Moodle Token.
- [x] **Renderer:** Crear vista de Tareas para el curso seleccionado.
- [x] **Main:** Implementar llamada a `mod_assign_get_submissions` para obtener entregas de una tarea.
- [x] **Main:** Lógica para parsear el texto interactivo de las entregas, buscando URLs válidas de Git (GitHub, GitLab, Bitbucket) y tokens de acceso si fuera necesario.
- [x] **Renderer:** Mostrar tabla/lista de estudiantes con su repositorio asociado (estado: pendiente, clonado, error).

## ⬇️ Sprint 3: Motor de Clonado Git
**Fases asociadas:** Fase 5
- [x] **Renderer:** Añadir botón "Clonar" por estudiante o "Clonar todos" en la vista de Entregas.
- [x] **Main (IPC):** Función nativa para que el usuario seleccione el directorio de destino (`dialog.showOpenDialog`).
- [x] **Main:** Enganchar la librería `simple-git` para hacer `git clone <repository_url> <destination>`.
- [x] **Main:** Generar un archivo `metadata.json` local junto a cada repositorio clonado (con la info del estudiante y URL origen).
- [x] **Renderer:** UI reactiva que muestre spinners en las tarjetas que se están clonando actualmente.

## 📊 Sprint 4: Análisis Git
**Fases asociadas:** Fase 6
- [x] **Main:** Usar `simple-git` para extraer el log (`git log --stat`, `--numstat`, `--date=iso`).
- [x] **Main:** Calcular métricas requeridas:
  - Total de commits.
  - Días activos de desarrollo.
  - Distribución temporal.
  - Detección de *“rush”* (alta concentración de commits en las últimas 48h antes de entrega).
- [x] **Renderer:** Construir el Dashboard de Análisis por Alumno.
  - Integrar gráficas con Chart.js o Recharts.

## 📝 Sprint 5: Feedback y Exportación
**Fases asociadas:** Fase 7 y Fase 8
- [x] **Main:** Generador de reportes en texto/Markdown en base a umbrales de métricas (ej. "Buen trabajo constante", "Falta de commits intermedios").
- [x] **Renderer:** Vista previa del feedback generado.
- [ ] *(Opcional)* **Main:** Implementar llamada a `mod_assign_save_grade` para enviar el feedback directamente como comentario a Moodle.
- [ ] Opciones para exportar resultados a CSV.

## 📦 Sprint 6: Empaquetado y Distribución
**Fases asociadas:** Fase 9
- [ ] Configurar `electron-builder.yml`.
- [ ] Añadir iconos multiplataforma (macOS, Windows, Linux).
- [ ] Scripts para generar instaladores (`.exe`, `.dmg`, `.AppImage`).
- [ ] Pruebas unitarias de parsing y cálculo, y pruebas e2e básicas del empaquetado.
