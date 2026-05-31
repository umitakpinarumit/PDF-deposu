import Tts from 'react-native-tts';

export type TtsLang = 'tr-TR' | 'en-US';

export interface TtsState {
  speaking:    boolean;
  lang:        TtsLang;
  sentenceIdx: number;
  sentences:   string[];
}

type Subscriber = (state: TtsState) => void;

function splitSentences(text: string): string[] {
  return text
    .replace(/([.?!;])\s+/g, '$1\n')
    .split(/\n+/)
    .map(s => s.trim())
    .filter(s => s.length > 0);
}

class TtsService {
  private _state: TtsState = { speaking: false, lang: 'tr-TR', sentenceIdx: 0, sentences: [] };
  private _subs = new Set<Subscriber>();
  private _totalSentences = 0;
  private _startCount     = 0;
  private _finishedCount  = 0;

  constructor() {
    Tts.getInitStatus().catch(() => {});

    // tts-start fires in queue order — no utteranceId matching needed
    Tts.addEventListener('tts-start', () => {
      if (this._totalSentences === 0) return;
      const idx = Math.min(this._startCount, this._totalSentences - 1);
      this._startCount += 1;
      this._set({ speaking: true, sentenceIdx: idx });
    });

    Tts.addEventListener('tts-finish', () => {
      this._finishedCount += 1;
      if (this._totalSentences > 0 && this._finishedCount >= this._totalSentences) {
        this._reset();
        this._set({ speaking: false, sentenceIdx: 0, sentences: [] });
      }
    });

    Tts.addEventListener('tts-cancel', () => {
      this._reset();
      this._set({ speaking: false, sentenceIdx: 0, sentences: [] });
    });

    Tts.addEventListener('tts-error', () => {
      this._reset();
      this._set({ speaking: false, sentenceIdx: 0, sentences: [] });
    });
  }

  private _reset() {
    this._totalSentences = 0;
    this._startCount     = 0;
    this._finishedCount  = 0;
  }

  private _set(partial: Partial<TtsState>) {
    this._state = { ...this._state, ...partial };
    this._subs.forEach(s => s(this._state));
  }

  subscribe(fn: Subscriber): () => void {
    this._subs.add(fn);
    fn(this._state);
    return () => { this._subs.delete(fn); };
  }

  async speak(text: string, lang: TtsLang) {
    this._reset();
    const sentences      = splitSentences(text);
    this._totalSentences = sentences.length;
    this._set({ lang, sentences, sentenceIdx: 0 });
    try { await Tts.setDefaultLanguage(lang); } catch {}
    sentences.forEach(s => Tts.speak(s.slice(0, 4000)));
  }

  stop() {
    this._reset();
    Tts.stop();
  }

  get state() { return this._state; }
}

export const ttsService = new TtsService();
