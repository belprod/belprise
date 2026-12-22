import { describe, expect, it } from 'vitest';
import type { EncodedPacket, Output } from 'mediabunny';
import { dropAudioPriming, qualitiesFor } from './playback';

describe('qualitiesFor', () => {
  it('produces one 720p at 3 Mbit/s, never above the master', () => {
    expect(qualitiesFor(2160)).toEqual([{ height: 720, bitrate: 3_000_000 }]);
    expect(qualitiesFor(1080)).toEqual([{ height: 720, bitrate: 3_000_000 }]);
    expect(qualitiesFor(720)).toEqual([{ height: 720, bitrate: 3_000_000 }]);
    expect(qualitiesFor(541)).toEqual([{ height: 540, bitrate: 3_000_000 }]);
  });
});

describe('dropAudioPriming', () => {
  it('drops the audio packets before zero and passes their decoder configuration on', async () => {
    const added: { timestamp: number; meta?: unknown }[] = [];
    const muxer = {
      addEncodedAudioPacket: (_track: unknown, packet: { timestamp: number }, meta?: unknown) => {
        added.push({ timestamp: packet.timestamp, meta });
        return Promise.resolve();
      },
    };
    const output = { _muxer: muxer } as unknown as Output;
    dropAudioPriming(output);
    const config = { decoderConfig: { codec: 'mp4a.40.2' } };
    const packet = (timestamp: number) => ({ timestamp, duration: 1024 / 48000 }) as EncodedPacket;
    await muxer.addEncodedAudioPacket(null, packet(-2048 / 48000), config);
    await muxer.addEncodedAudioPacket(null, packet(-1024 / 48000), { decoderConfig: undefined });
    await muxer.addEncodedAudioPacket(null, packet(-64 / 48000), { decoderConfig: undefined });
    await muxer.addEncodedAudioPacket(null, packet(960 / 48000));
    expect(added.map((a) => Math.round(a.timestamp * 48000))).toEqual([-64, 960]);
    expect(added[0]!.meta).toEqual(config);
    expect(added[1]!.meta).toBeUndefined();
    // Only the first packet written gets the configuration again.
  });

  it('changes nothing when the muxer is not there', () => {
    expect(() => dropAudioPriming({} as Output)).not.toThrow();
  });
});
