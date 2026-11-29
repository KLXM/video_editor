/*
 * Subtitles without <track> for videos of the video editor (website).
 *
 * iOS 18 (Safari): a <video> with several <track> children fails when played with MEDIA_ERR_SRC_NOT_SUPPORTED,
 * although video, WebVTT and MIME types are fine (videojs/video.js#9648). This script takes over every <track>
 * of a <video data-video-editor-tracks>: the same track via addTextTrack(), the WebVTT fetched and added as
 * VTTCue, the element removed. The browser's own subtitle menu (also in the iOS fullscreen) lists the tracks;
 * a track marked `default` is shown. Without JavaScript the <track> elements stay.
 *
 * Videos inside <ncss-video-player> are skipped – the NativeCSS player (≥ 1.5.2) does the same itself.
 */
(function () {
  "use strict";

  if (typeof HTMLMediaElement === "undefined" || typeof window.VTTCue !== "function") {
    return;
  }

  function parseVtt(text) {
    const toSec = (s) => s.trim().split(":").reverse().reduce((sum, v, i) => sum + parseFloat(v.replace(",", ".")) * 60 ** i, 0);
    const cues = [];
    String(text).replace(/\r\n?/g, "\n").split(/\n{2,}/).forEach((block) => {
      const lines = block.split("\n");
      const at = lines.findIndex((l) => l.includes("-->"));
      if (at === -1) {
        return; // header, NOTE, STYLE, REGION
      }
      const [from, rest] = lines[at].split("-->");
      const end = rest.trim().split(/\s+/)[0];
      const body = lines.slice(at + 1).join("\n").trim();
      if (body) {
        cues.push({ start: toSec(from), end: toSec(end), text: body });
      }
    });
    return cues;
  }

  function adopt(video) {
    if (video.dataset.videoEditorTracks === "done" || video.closest("ncss-video-player") || typeof video.addTextTrack !== "function") {
      return;
    }
    video.dataset.videoEditorTracks = "done";
    Array.from(video.querySelectorAll("track")).forEach((el) => {
      const src = el.getAttribute("src");
      if (!src) {
        return;
      }
      const kind = el.kind || "subtitles";
      const track = video.addTextTrack(kind, el.label, el.srclang);
      const show = el.default && kind !== "chapters" && kind !== "metadata";
      track.mode = kind === "chapters" || kind === "metadata" ? "hidden" : "disabled";
      el.parentNode.removeChild(el);
      fetch(src, { credentials: "same-origin" }).then((r) => (r.ok ? r.text() : "")).then((text) => {
        parseVtt(text).forEach((c) => {
          try {
            track.addCue(new VTTCue(c.start, c.end, c.text));
          } catch (e) { /* invalid times */ }
        });
        if (show) {
          track.mode = "showing";
        }
      }).catch(() => {});
    });
  }

  function run(root) {
    root.querySelectorAll("video[data-video-editor-tracks]").forEach(adopt);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => run(document));
  } else {
    run(document);
  }
  // videos added later (e.g. content loaded into the page)
  new MutationObserver((records) => {
    records.forEach((r) => r.addedNodes.forEach((n) => {
      if (n.nodeType === 1) {
        if (n.matches("video[data-video-editor-tracks]")) {
          adopt(n);
        } else {
          run(n);
        }
      }
    }));
  }).observe(document.documentElement, { childList: true, subtree: true });
})();
