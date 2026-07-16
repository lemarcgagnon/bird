# Browser dependency provenance

Audit date: 2026-07-15

## Three.js

- Runtime dependency: `three.module.min.js`
- Pinned revision embedded in the file: **r128**
- License: MIT, three.js authors
- Authoritative project: <https://github.com/mrdoob/three.js>
- Package registry: <https://www.npmjs.com/package/three>
- Canonical repository copy: `app/vendor/three.module.min.js`
- Published runtime mirror: `server-php/public/assets/three.module.min.js`
- Audit SHA-256: `e78f90fcb001e5be889fdaf70b2754473e5d93de23f1bb5dcd18a7101d996dea`

The two repository copies were byte-identical at the audit date. The cPanel
builder copies the canonical file to both public runtime locations and the
artifact smoke compares the bytes.

r128 is substantially behind the current upstream line (npm reported 0.185.1
at the audit date). It must not be replaced as a blind file swap: the app uses
old geometry/material APIs and needs the upstream migration guides between the
pinned and target revisions.

## Safe upgrade procedure

1. Select one exact upstream release and record its npm version, release URL,
   license and downloaded SHA-256 here.
2. Review every intervening upstream migration guide that affects renderer,
   geometry, material, color-space, loader and module behavior.
3. Replace only the canonical vendor file, then rebuild/mirror through the
   artifact script; never fetch Three.js from a CDN at runtime.
4. Run `scripts/test-all.sh`, inspect the desktop and 320-390 px viewer, and
   compare generated geometry, lighting, camera controls and library previews.
5. Record the reviewed artifact hash and roll back to the prior file if any
   visual or geometry contract changes unexpectedly.

Until that compatibility work is scheduled, r128 remains a known maintenance
risk rather than an unreviewed launch-time upgrade.
