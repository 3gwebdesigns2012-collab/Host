# Part 12 Voice-Recording Studio & AI Audio Engine

## Browser Recording Permissions
`.htaccess`, `public/.htaccess`, and `SecurityHeadersMiddleware` grant `Permissions-Policy: geolocation=(self), camera=(self), microphone=(self)` on standard routes (checkout 3DS routes remain locked to `camera=(), microphone=()`).

## Recording Controls
- 3-2-1 visual countdown before rolling.
- Pause / Resume / Stop & Export with live recording timer (`MM:SS`).
- Real-time scrolling **Teleprompter** overlay visible to the speaker on screen and **automatically excluded** from the exported canvas video stream.
- Adjustable teleprompter scroll speed and camera background sensitivity sliders.

## Live Vocal Enhancement Chain (Web Audio API)
`getUserMedia(echoCancellation, noiseSuppression, autoGainControl)` → `85 Hz High-Pass Rumble Filter` → `3.2 kHz Peaking Presence Boost (+3.5 dB)` → `DynamicsCompressor (-22 dB threshold, 4:1 ratio)` → `AnalyserNode` (live level meter + clipping/silence warnings) → `MediaStreamDestination`.

## 50 Music Tracks w/ Auto-Ducking & 24 AI Voices
- **Music (`VideoMusicLibrarySeeder` #120):** 50 royalty-free synthesized Web Audio tracks across broadcast, corporate, afrobeats, ambient, electronic, and house styles. Speaking automatically ducks music gain (-12 to -14 dB) with smooth ramp recovery.
- **AI TTS Voices (`AIVoiceLibrarySeeder` #121):** 24 localized accents across English (KE, NG, ZA, GB, US, UG), Kiswahili (KE, TZ), French (SN, CI, MA), Arabic (EG), Portuguese (AO, MZ), and Luganda.
