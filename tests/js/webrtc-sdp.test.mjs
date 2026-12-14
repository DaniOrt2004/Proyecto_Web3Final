import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeRemoteDescription } from '../../resources/js/webrtc-sdp.js';

test('removes legacy SSRC attributes from audio and normalizes line endings', () => {
    const result = normalizeRemoteDescription({
        type: 'offer',
        sdp: [
            'v=0',
            'm=audio 9 UDP/TLS/RTP/SAVPF 111',
            'a=msid:stream-1 track-1',
            'a=ssrc:123 msid:stream-1 track-1',
            'a=ssrc:123 cname:private-cname',
            'a=ssrc-group:FID 123 124',
            'a=fingerprint:sha-256 AA:BB',
        ].join('\n'),
    });

    assert.equal(result.type, 'offer');
    assert.match(result.sdp, /\r\na=msid:stream-1 track-1\r\n/);
    assert.doesNotMatch(result.sdp, /a=ssrc(?::\d+\s|-group:)/);
    assert.match(result.sdp, /a=fingerprint:sha-256 AA:BB/);
    assert.doesNotMatch(result.sdp, /(?<!\r)\n/);
});

test('moves SSRC msid to the audio media section when it is the only track association', () => {
    const sdp = [
        'v=0',
        'm=audio 9 UDP/TLS/RTP/SAVPF 111',
        'a=ssrc:123 msid:audio-stream audio-track',
        'm=video 9 UDP/TLS/RTP/SAVPF 96',
        'a=msid:video-stream video-track',
        'a=ssrc:456 msid:video-stream video-track',
    ].join('\r\n');

    const result = normalizeRemoteDescription({ type: 'answer', sdp });

    assert.match(result.sdp, /m=audio[^\r\n]*\r\na=msid:audio-stream audio-track/);
    assert.doesNotMatch(result.sdp, /a=ssrc:123 msid:/);
    assert.match(result.sdp, /a=ssrc:456 msid:video-stream video-track/);
});

test('keeps Opus and removes incompatible auxiliary audio payloads while preserving other media', () => {
    const result = normalizeRemoteDescription({
        type: 'offer',
        sdp: [
            'v=0',
            'm=audio 9 UDP/TLS/RTP/SAVPF 111 126 110 13 8',
            'a=rtpmap:111 opus/48000/2',
            'a=fmtp:111 minptime=10;useinbandfec=1',
            'a=rtpmap:126 telephone-event/8000',
            'a=fmtp:126 0-16',
            'a=rtpmap:110 telephone-event/48000',
            'a=fmtp:110 0-16',
            'a=rtpmap:13 CN/8000',
            'a=rtpmap:8 PCMA/8000',
            'a=rtcp-xr:rcvr-rtt=all',
            'a=rtcp-rsize',
            'a=rtcp-mux',
            'a=rtpmap:63 red/48000/2',
            'a=fmtp:63 111/111',
            'a=msid:audio-stream audio-track',
            'm=video 9 UDP/TLS/RTP/SAVPF 96',
            'a=rtpmap:126 telephone-event/8000',
        ].join('\r\n'),
    });

    const audio = result.sdp.split(/(?=^m=video)/m)[0];
    assert.match(audio, /m=audio[^\r\n]* 111\r\n/);
    assert.match(audio, /a=rtpmap:111 opus\/48000\/2/);
    assert.doesNotMatch(audio, /telephone-event|\bCN\/|PCMA/i);
    assert.doesNotMatch(audio, /(?:rtpmap|fmtp|rtcp-fb):(?:126|110|13|8)\b/);
    assert.doesNotMatch(audio, /a=fmtp:/i);
    assert.match(audio, /a=rtcp-xr:rcvr-rtt=all/);
    assert.match(audio, /a=rtcp-rsize/);
    assert.doesNotMatch(audio, /a=rtpmap:8 PCMA\/8000/);
    assert.match(audio, /a=rtcp-mux/);
    assert.match(result.sdp.split(/(?=^m=video)/m)[1], /a=rtpmap:126 telephone-event\/8000/);
});

test('does not remove an optional mapping when it is the only audio format', () => {
    const sdp = ['v=0', 'm=audio 9 UDP/TLS/RTP/SAVPF 126', 'a=rtpmap:126 telephone-event/8000'].join('\r\n');
    const result = normalizeRemoteDescription({ type: 'offer', sdp });
    assert.match(result.sdp, /m=audio[^\r\n]* 126\r\n/);
    assert.match(result.sdp, /a=rtpmap:126 telephone-event\/8000/);
});

test('rejects descriptions that cannot be applied as a remote offer or answer', () => {
    assert.throws(() => normalizeRemoteDescription({ type: 'rollback', sdp: '' }), TypeError);
    assert.throws(() => normalizeRemoteDescription({ type: 'offer' }), TypeError);
});
