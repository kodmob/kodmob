// Pencere ile ana süreç arasında yalnızca iki iş (kurulum sihirbazı): Node ve Electron sayfaya açılmaz.
const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('masaustu', {
    kurulum: (degerler) => ipcRenderer.invoke('kurulum', degerler),
    bilgi: () => ipcRenderer.invoke('bilgi'),
});
