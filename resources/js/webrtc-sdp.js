/**
 * Keep the browser-generated SDP intact, apart from translating legacy audio
 * SSRC track labels to the equivalent media-level msid form for strict parsers.
 */
export function normalizeRemoteDescription(description) {
    if (!description || !['offer', 'answer'].includes(description.type) || typeof description.sdp !== 'string') {
        throw new TypeError('La descripción remota de audio no tiene un formato válido.');
    }

    const normalizedSdp = description.sdp.replace(/\r\n|\r|\n/g, '\r\n');
    const sections = normalizedSdp.split(/(?=^m=)/m);
    const sdp = sections.map(section => {
        const lines = section.split('\r\n');
        const audioIndex = lines.findIndex(line => /^m=audio\s/.test(line));
        if (audioIndex < 0) return section;
        // Opus fmtp parameters are optional; omit them for strict SDP parsers.
        let normalizedLines = lines.filter(line => !/^a=fmtp:\d+\b/i.test(line));

        // Keep only Opus for audio when available. Some browser SDP parsers
        // reject otherwise valid mappings such as PCMA, DTMF, or comfort noise.
        const opusPayloads = normalizedLines
            .map(line => /^a=rtpmap:(\d+)\s+opus\/48000(?:\/|$)/i.exec(line)?.[1])
            .filter(Boolean);
        const optionalPayloads = normalizedLines
            .map(line => /^a=rtpmap:(\d+)\s+(?:telephone-event|CN)(?:\/|$)/i.exec(line)?.[1])
            .filter(Boolean);
        const media = normalizedLines[audioIndex].split(/\s+/);
        const mediaPayloads = media.slice(3);
        const opusMediaPayloads = mediaPayloads.filter(payload => opusPayloads.includes(payload));
        if (opusMediaPayloads.length) {
            media.splice(3, media.length - 3, ...opusMediaPayloads);
            normalizedLines[audioIndex] = media.join(' ');
            const keepPayloads = new Set(opusMediaPayloads);
            normalizedLines = normalizedLines.filter(line => {
                const attribute = /^a=(?:rtpmap|fmtp|rtcp-fb):(\d+)\b/i.exec(line);
                return !attribute || keepPayloads.has(attribute[1]);
            });
        } else if (optionalPayloads.length) {
            const voicePayloads = mediaPayloads.filter(payload => !optionalPayloads.includes(payload));
            if (voicePayloads.length) {
                media.splice(3, media.length - 3, ...voicePayloads);
                normalizedLines[audioIndex] = media.join(' ');
                const removedPayloads = new Set(optionalPayloads);
                normalizedLines = normalizedLines.filter(line => {
                    const attribute = /^a=(?:rtpmap|fmtp|rtcp-fb):(\d+)\b/i.exec(line);
                    return !attribute || !removedPayloads.has(attribute[1]);
                });
            }
        }

        const legacyMsid = /^a=ssrc:\d+ msid:([^\s]+)(?:\s+([^\s]+))?$/;
        const ssrcLines = normalizedLines.filter(line => /^a=ssrc(?::\d+\s|-group:)/.test(line));
        if (!ssrcLines.length) return normalizedLines.join('\r\n');

        if (!normalizedLines.some(line => line.startsWith('a=msid:'))) {
            const legacyTrack = ssrcLines.map(line => legacyMsid.exec(line)).find(Boolean);
            if (legacyTrack) {
                const [, streamId, trackId] = legacyTrack;
                normalizedLines.splice(audioIndex + 1, 0, `a=msid:${streamId}${trackId ? ` ${trackId}` : ''}`);
            }
        }

        return normalizedLines.filter(line => !/^a=ssrc(?::\d+\s|-group:)/.test(line)).join('\r\n');
    }).join('');

    return { type: description.type, sdp };
}
