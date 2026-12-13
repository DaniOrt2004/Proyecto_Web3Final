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
        if (!/^m=(?:audio|video)(?:\s|$)/m.test(section)) return section;
        const legacyMsid = /^a=ssrc:\d+ msid:([^\s]+)(?:\s+([^\s]+))?$/;
        const ssrcLines = lines.filter(line => /^a=ssrc(?::\d+\s|-group:)/.test(line));
        if (!ssrcLines.length) return section;

        if (!lines.some(line => line.startsWith('a=msid:'))) {
            const legacyTrack = ssrcLines.map(line => legacyMsid.exec(line)).find(Boolean);
            if (legacyTrack) {
                const [, streamId, trackId] = legacyTrack;
                const mediaLineIndex = lines.findIndex(line => /^m=(?:audio|video)/.test(line));
                lines.splice(mediaLineIndex + 1, 0, `a=msid:${streamId}${trackId ? ` ${trackId}` : ''}`);
            }
        }

        return lines.filter(line => !/^a=ssrc(?::\d+\s|-group:)/.test(line)).join('\r\n');
    }).join('');

    return { type: description.type, sdp };
}
