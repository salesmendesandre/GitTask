<p align="center">
  <img src="logos/logo_gittask_sin_fondo.png" alt="GitTask Logo" width="300" />
</p>

<h1 align="center">GitTask</h1>

<p align="center">
  <strong>Evaluación automática, auditoría y clonación masiva de código universitario.</strong>
</p>

---

**GitTask** es una aplicación de escritorio diseñada para transformar la enseñanza de la ingeniería de software y programación. Integra la potencia y seguridad de **Moodle** con las analíticas del mundo real de los repositorios de **Git**. Su propósito es ayudar al profesorado a gestionar, clonar masivamente y evaluar decenas o cientos de prácticas de alumnos sin depender de ecosistemas cerrados y salvaguardando la privacidad y soberanía de los datos de la institución (Offline-First).

📖 **[Consulta la Memoria de Resultados completa del proyecto (PDF)](MemoriaDeResultados/GitTASK_MemoriaResultados.pdf)**

## ✨ Funcionalidades Principales

*   🎓 **Integración Inconsútil con Moodle**: Navega por tus cursos y tareas directamente desde la aplicación iniciando sesión con tu cuenta de profesor. No requiere que el alumno use plataformas ajenas, solo debe pegar la URL de su repositorio en la entrega habitual.
*   🚀 **Clonador Masivo de Repositorios**: Descarga de golpe todos los repositorios entregados por los alumnos en una tarea. Autenticación basada en Tokens de Acceso (PATs) para clonar proyectos de GitHub, GitLab, o servidores autoalojados de la universidad.
*   📊 **Dashboard de Auditoría Estática**: Identifica patrones sospechosos. Analiza los historiales de *commits*, mide los picos de actividad (frecuencia) y genera gráficos de esfuerzo por estudiante. ¡Detecta "prácticas de última noche" o entregas con un solo *commit* gigante!
*   💻 **Visor de Código Integrado (Monaco Editor)**: Lee y evalúa el código del alumno sin salir de la plataforma gracias al editor integrado, u opta por lanzar directamente los repositorios al editor local (como VS Code).
*   🌐 **Arquitectura Offline-First**: Una vez sincronizadas y clonadas las entregas, evalúa sin necesidad de conexión a internet o la plataforma Moodle. Las estadísticas se calculan localmente y se pueden exportar a `.csv`.

## 📸 Escaparate Visual

### Integración Moodle y Gestión de Cursos
Conéctate directamente a Moodle para gestionar tus asignaturas.
![Dashboard Cursos](MemoriaDeResultados/media/03_dashboard_cursos.png)

### Sincronización y Clonación
Inspecciona qué alumnos han entregado correctamente sus URLs de repositorio e inicializa el clonado masivo a tu equipo docente.
![Detalle de tarea y Clonado](MemoriaDeResultados/media/05_detalle_tarea_clonar.png)

### Auditoría y Analítica de Git
Supervisa el desarrollo temporal y la contribución de código de los alumnos con gráficos avanzados de esfuerzo.
![Gráficos de Auditoría](MemoriaDeResultados/media/09_auditoria_graficos.png)

### Visor de Código Integrado
Explora la estructura de archivos y revisa el código fuente de las entregas de forma inmersiva sin abandonar la aplicación gracias al Monaco Editor.
![Visor de Código Java](MemoriaDeResultados/media/16_visor_codigo_java.png)

### Modo de Auditoría Offline Local
Accede a tus espacios de trabajo y proyectos cacheados en cualquier momento y exporta informes analíticos desde el *Local Workspace Dashboard*.
![Modo Offline Local](MemoriaDeResultados/media/17_modo_offline.png)

## 🛠️ Tecnologías Utilizadas

*   **Core**: Electron
*   **Frontend**: Vue 3 + Vite, con Composition API y TypeScript
*   **UI/Styling**: Tailwind CSS + PrimeVue + PrimeIcons
*   **Analíticas Visuales**: Chart.js
*   **Editor**: `@guolao/vue-monaco-editor` para lectura y visualización de código in-app.
*   **Motor Git**: `simple-git` para delegación e integración de comandos locales de Git.

## 🚀 Instalación y Desarrollo Local

### Pre-requisitos
*   Tener **Node.js** (>= 20) instalado.
*   Tener **Git** instalado nativamente en el sistema.
*   (*Recomendado*) Visual Studio Code con el comando `code` habilitado en tu PATH.

### Instrucciones

1. **Clonar el proyecto**
   ```bash
   git clone https://github.com/salesmendesandre/GitTask.git
   cd GitTask
   ```

2. **Instalar dependencias**
   ```bash
   npm install
   ```

3. **Ejecutar el entorno de desarrollo**
   Iniciará el servidor de Vite y levantará la ventana de Electron en modo Dev.
   ```bash
   npm run dev
   ```

4. **Compilar los ejecutables de producción**
   Para generar el `.dmg` en macOS o `.exe` en Windows:
   ```bash
   npm run build
   ```
   > Los binarios se alojarán automáticamente en la carpeta `/release`.

## 📦 Releases

Las distribuciones de esta aplicación están gestionadas de forma automatizada. Consulta la sección de [Releases de GitHub](https://github.com/salesmendesandre/GitTask/releases) para descargar el instalador compilado listo para tu sistema operativo.

---
> *Desarrollado como proyecto académico y herramienta para la innovación docente en la evaluación de competencias de desarrollo de software.*
