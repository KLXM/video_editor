/*
 * Anbindung an fluid: „Video bearbeiten“ öffnet das Video im Medienpool in einem neuen Tab – die Eingabe im
 * Formular bleibt erhalten (Klxm\VideoEditor\FluidDialog).
 */
(() => {
  'use strict';
  window.fluid.registerDialog('video_editor', {
    async run(action, ctx) {
      if (!ctx.config.url) return null;
      window.open(String(ctx.config.url).replace(/&amp;/g, '&').replace('__FILE__', encodeURIComponent(ctx.file)), '_blank', 'noopener');
      return null;   // nichts geändert, solange der Tab offen ist
    },
  });
})();
