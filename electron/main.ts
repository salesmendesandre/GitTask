import { app, BrowserWindow, ipcMain, dialog, shell } from 'electron'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
import fs from 'node:fs'
import { exec } from 'node:child_process'
import { moodleService } from './services/moodleService.js'
import { gitService } from './services/gitService.js'
import { analyzerService } from './services/analyzerService.js'
const __dirname = path.dirname(fileURLToPath(import.meta.url))

// The built directory structure
process.env.APP_ROOT = path.join(__dirname, '..')

// 🚧 Use ['ENV_NAME'] avoid vite:define plugin - Vite@2.x
export const VITE_DEV_SERVER_URL = process.env['VITE_DEV_SERVER_URL']
export const MAIN_DIST = path.join(process.env.APP_ROOT, 'dist-electron')
export const RENDERER_DIST = path.join(process.env.APP_ROOT, 'dist')

process.env.VITE_PUBLIC = VITE_DEV_SERVER_URL ? path.join(process.env.APP_ROOT, 'public') : RENDERER_DIST

let win: BrowserWindow | null

function createWindow() {
  win = new BrowserWindow({
    icon: path.join(process.env.VITE_PUBLIC, 'gittask-logo.png'),
    width: 1400,
    height: 900,
    titleBarStyle: 'hidden',
    backgroundColor: '#f8fafc',
    webPreferences: {
      preload: path.join(__dirname, 'preload.mjs'),
    },
  })

  // Test active push message to Renderer-process.
  win.webContents.on('did-finish-load', () => {
    win?.webContents.send('main-process-message', (new Date).toLocaleString())
  })

  if (VITE_DEV_SERVER_URL) {
    win.loadURL(VITE_DEV_SERVER_URL)
  } else {
    // win.loadFile('dist/index.html')
    win.loadFile(path.join(RENDERER_DIST, 'index.html'))
  }
}

// Quit when all windows are closed, except on macOS. There, it's common
// for applications and their menu bar to stay active until the user quits
// explicitly with Cmd + Q.
app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') {
    app.quit()
    win = null
  }
})

app.on('activate', () => {
  // On OS X it's common to re-create a window in the app when the
  // dock icon is clicked and there are no other windows open.
  if (BrowserWindow.getAllWindows().length === 0) {
    createWindow()
  }
})

app.whenReady().then(() => {
  // Configuracion IPC de Login de Moodle
  ipcMain.handle('moodle-login', async (_event, domain: string) => {
    try {
      const token = await moodleService.authenticate(domain)
      return { success: true, token }
    } catch (error: any) {
      return { success: false, error: error.message }
    }
  })

  ipcMain.handle('moodle-get-courses', async (_event, domain: string, token: string) => {
    try {
      const courses = await moodleService.getCourses(domain, token)
      return { success: true, courses }
    } catch (error: any) {
      return { success: false, error: error.message }
    }
  })

  ipcMain.handle('moodle-get-assignments', async (_event, domain: string, token: string, courseId: number) => {
    try {
      const assignments = await moodleService.getAssignments(domain, token, courseId)
      return { success: true, assignments }
    } catch (error: any) {
      return { success: false, error: error.message }
    }
  })

  ipcMain.handle('moodle-get-submissions', async (_event, domain: string, token: string, assignmentId: number, courseId: number) => {
    try {
      const submissions = await moodleService.getSubmissions(domain, token, assignmentId, courseId)
      return { success: true, submissions }
    } catch (error: any) {
      return { success: false, error: error.message }
    }
  })

  ipcMain.handle('select-directory', async () => {
    const result = await dialog.showOpenDialog(win!, {
      properties: ['openDirectory']
    })
    if (result.canceled || result.filePaths.length === 0) {
      return { success: false }
    }
    return { success: true, path: result.filePaths[0] }
  })

  ipcMain.handle('git-clone', async (_event, repoUrl: string, repoToken: string | null, targetBasePath: string, metadata: any) => {
    try {
      const result = await gitService.cloneWithMetadata(repoUrl, repoToken, targetBasePath, metadata)
      return result
    } catch (error: any) {
      return { success: false, message: error.message }
    }
  })

  ipcMain.handle('git-sync', async (_event, targetPath: string) => {
    return await gitService.pullRepo(targetPath)
  })

  ipcMain.handle('git-analyze', async (_event, targetPath: string) => {
    try {
      const logResponse = await gitService.getGitLog(targetPath);
      if (!logResponse.success) {
        return logResponse;
      }
      const metrics = analyzerService.analyzeCommits(logResponse.all || []);
      const feedback = analyzerService.generateFeedback(metrics);
      return { success: true, metrics, feedback }
    } catch (error: any) {
      return { success: false, message: error.message }
    }
  })

  ipcMain.handle('save-manual-feedback', async (_event, repoPath: string, text: string) => {
    try {
      fs.writeFileSync(path.join(repoPath, 'evaluacion.md'), text, 'utf8')
      return { success: true }
    } catch (e: any) {
      return { success: false, message: e.message }
    }
  })

  ipcMain.handle('moodle-get-assignment-grading', async (_event, domain: string, token: string, courseId: number, assignmentId: number) => {
    try {
      const grading = await moodleService.getAssignmentGrading(domain, token, courseId, assignmentId);
      return { success: true, grading };
    } catch (e: any) {
      return { success: false, message: e.message };
    }
  });

  ipcMain.handle('moodle-save-feedback', async (_event, domain: string, token: string, assignmentId: number, userId: number, feedbackText: string, grade: number = -1) => {
    try {
      const data = await moodleService.saveFeedback(domain, token, assignmentId, userId, feedbackText, grade);
      return { success: true, data };
    } catch (e: any) {
      return { success: false, message: e.message };
    }
  });

  ipcMain.handle('moodle-get-participants', async (_event, domain: string, token: string, assignmentId: number) => {
    try {
      const participants = await moodleService.getParticipants(domain, token, assignmentId);
      return { success: true, participants };
    } catch (e: any) {
      return { success: false, message: e.message };
    }
  });

  ipcMain.handle('moodle-get-grades', async (_event, domain: string, token: string, assignmentId: number) => {
    try {
      const grades = await moodleService.getGrades(domain, token, assignmentId);
      return { success: true, grades };
    } catch (e: any) {
      return { success: false, message: e.message };
    }
  });

  ipcMain.handle('moodle-save-extension', async (_event, domain: string, token: string, assignmentId: number, userId: number, extraDays: number) => {
    try {
      const data = await moodleService.saveUserExtension(domain, token, assignmentId, userId, extraDays);
      return { success: true, data };
    } catch (e: any) {
      return { success: false, message: e.message };
    }
  });

  ipcMain.handle('read-manual-feedback', async (_event, repoPath: string) => {
    try {
      const fbPath = path.join(repoPath, 'evaluacion.md')
      if (fs.existsSync(fbPath)) {
        return { success: true, text: fs.readFileSync(fbPath, 'utf8') }
      }
      return { success: true, text: '' }
    } catch (e: any) {
      return { success: false, message: e.message }
    }
  })

  ipcMain.handle('git-get-commit-files', async (_event, targetPath: string, hash: string) => {
    try {
      const result = await gitService.getCommitFiles(targetPath, hash);
      return result;
    } catch (error: any) {
      return { success: false, message: error.message };
    }
  })

  ipcMain.handle('git-get-file-content', async (_event, targetPath: string, hash: string, filePath: string) => {
    try {
      const result = await gitService.getFileContentAtHash(targetPath, hash, filePath);
      return result;
    } catch (error: any) {
      return { success: false, message: error.message };
    }
  })

  ipcMain.handle('scan-local-workspace', async () => {
    try {
      const result = await dialog.showOpenDialog({ properties: ['openDirectory'] });
      if (result.canceled || result.filePaths.length === 0) {
        return { success: false, cancel: true };
      }

      const basePath = result.filePaths[0];
      const items = fs.readdirSync(basePath);
      const repos = [];

      for (const item of items) {
        const itemPath = path.join(basePath, item);
        const stat = fs.statSync(itemPath);
        if (stat.isDirectory()) {
          const metaPath = path.join(itemPath, 'gittask_metadata.json');
          if (fs.existsSync(metaPath)) {
            try {
              const metaContent = fs.readFileSync(metaPath, 'utf8');
              const metadata = JSON.parse(metaContent);
              repos.push({
                targetPath: itemPath,
                studentName: metadata.fullname,
                metadata: metadata
              });
            } catch (e) {
              console.error('Error parsing metadata', metaPath);
            }
          }
        }
      }

      return { success: true, basePath, repos };
    } catch (error: any) {
      return { success: false, message: error.message };
    }
  });

  ipcMain.handle('export-csv', async (_event, csvContent: string, defaultPath: string = 'reporte_gittask.csv') => {
    try {
      const result = await dialog.showSaveDialog({
        defaultPath,
        filters: [{ extensions: ['csv'], name: 'CSV File' }]
      });
      if (result.canceled || !result.filePath) return { success: false, cancel: true };

      fs.writeFileSync(result.filePath, csvContent, 'utf8');
      return { success: true, path: result.filePath };
    } catch (error: any) {
      return { success: false, message: error.message };
    }
  });

  ipcMain.handle('open-vscode', async (_event, targetPath: string) => {
    return new Promise((resolve) => {
      exec(`code "${targetPath}"`, (error) => {
        if (error) {
          console.error("No se pudo abrir VS Code:", error);
          resolve({ success: false, message: "No se encontro el comando 'code'. Verifica tu instalacion de VS Code." });
        } else {
          resolve({ success: true });
        }
      });
    });
  });

  ipcMain.handle('check-dependencies', async () => {
    const checkCommand = (cmd: string): Promise<boolean> => {
      return new Promise((resolve) => {
        exec(cmd, (error) => {
          resolve(!error);
        });
      });
    };

    const hasGit = await checkCommand('git --version');
    const hasCode = await checkCommand('code --version');

    return { hasGit, hasCode };
  });

  ipcMain.handle('open-external', async (_event, url: string) => {
    try {
      await shell.openExternal(url);
      return { success: true };
    } catch (e: any) {
      return { success: false, message: e.message };
    }
  });

  createWindow()
})
