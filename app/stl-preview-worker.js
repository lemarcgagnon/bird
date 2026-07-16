'use strict';

function createBoundsTracker() {
  return {
    min: [Infinity, Infinity, Infinity],
    max: [-Infinity, -Infinity, -Infinity],
  };
}

function updateBounds(bounds, x, y, z) {
  [x, y, z].forEach((value, axis) => {
    if (!Number.isFinite(value)) throw new Error('stl_non_finite');
    bounds.min[axis] = Math.min(bounds.min[axis], value);
    bounds.max[axis] = Math.max(bounds.max[axis], value);
  });
}

function parseBinary(bytes, maxTriangles) {
  if (bytes.byteLength < 84) return null;
  const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
  const triangleCount = view.getUint32(80, true);
  const expectedBytes = 84 + (triangleCount * 50);
  if (triangleCount <= 0 || expectedBytes > bytes.byteLength) return null;
  if (triangleCount > maxTriangles) throw new Error('stl_triangle_limit');

  const bounds = createBoundsTracker();
  const positions = new Float32Array(triangleCount * 9);
  for (let triangleIndex = 0; triangleIndex < triangleCount; triangleIndex += 1) {
    const sourceBase = 84 + (triangleIndex * 50) + 12;
    const targetBase = triangleIndex * 9;
    for (let coordinate = 0; coordinate < 9; coordinate += 1) {
      positions[targetBase + coordinate] = view.getFloat32(sourceBase + (coordinate * 4), true);
    }
    for (let vertex = 0; vertex < 3; vertex += 1) {
      const offset = targetBase + (vertex * 3);
      updateBounds(bounds, positions[offset], positions[offset + 1], positions[offset + 2]);
    }
  }
  return { triangleCount, positions, bounds };
}

function vertexRegex() {
  return /vertex\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)/gi;
}

function parseAscii(bytes, maxTriangles) {
  const text = new TextDecoder('utf-8', { fatal: false }).decode(bytes);
  const regex = vertexRegex();
  let vertexCount = 0;
  while (regex.exec(text) !== null) vertexCount += 1;
  const triangleCount = Math.floor(vertexCount / 3);
  if (triangleCount <= 0) return null;
  if (triangleCount > maxTriangles) throw new Error('stl_triangle_limit');

  const bounds = createBoundsTracker();
  const positions = new Float32Array(triangleCount * 9);
  regex.lastIndex = 0;
  let coordinate = 0;
  let match;
  while (coordinate < positions.length && (match = regex.exec(text)) !== null) {
    const x = Number(match[1]);
    const y = Number(match[2]);
    const z = Number(match[3]);
    updateBounds(bounds, x, y, z);
    positions[coordinate] = x;
    positions[coordinate + 1] = y;
    positions[coordinate + 2] = z;
    coordinate += 3;
  }
  return { triangleCount, positions, bounds };
}

function averageTriangleEdge(positions) {
  const triangleCount = Math.floor(positions.length / 9);
  const sampleCount = Math.min(triangleCount, 12000);
  let total = 0;
  let measured = 0;
  for (let sample = 0; sample < sampleCount; sample += 1) {
    const triangleIndex = Math.min(
      triangleCount - 1,
      Math.floor((sample * triangleCount) / sampleCount)
    );
    const offset = triangleIndex * 9;
    const ax = positions[offset];
    const ay = positions[offset + 1];
    const az = positions[offset + 2];
    const bx = positions[offset + 3];
    const by = positions[offset + 4];
    const bz = positions[offset + 5];
    const cx = positions[offset + 6];
    const cy = positions[offset + 7];
    const cz = positions[offset + 8];
    total += Math.hypot(bx - ax, by - ay, bz - az);
    total += Math.hypot(cx - bx, cy - by, cz - bz);
    total += Math.hypot(ax - cx, ay - cy, az - cz);
    measured += 3;
  }
  return measured > 0 ? total / measured : 0;
}

function clusterKey(x, y, z, bounds, cellSize, cellsX, cellsY) {
  const ix = Math.max(0, Math.floor((x - bounds.min[0]) / cellSize));
  const iy = Math.max(0, Math.floor((y - bounds.min[1]) / cellSize));
  const iz = Math.max(0, Math.floor((z - bounds.min[2]) / cellSize));
  return ix + (cellsX * (iy + (cellsY * iz)));
}

function sortedFaceKey(a, b, c) {
  if (a > b) [a, b] = [b, a];
  if (b > c) [b, c] = [c, b];
  if (a > b) [a, b] = [b, a];
  return `${a}:${b}:${c}`;
}

function clusterGeometry(positions, bounds, cellSize) {
  const sizeX = Math.max(0, bounds.max[0] - bounds.min[0]);
  const sizeY = Math.max(0, bounds.max[1] - bounds.min[1]);
  const cellsX = Math.max(1, Math.ceil(sizeX / cellSize) + 1);
  const cellsY = Math.max(1, Math.ceil(sizeY / cellSize) + 1);
  const clusterByCell = new Map();
  const sumsX = [];
  const sumsY = [];
  const sumsZ = [];
  const counts = [];
  const vertexClusters = new Int32Array(positions.length / 3);

  for (let vertex = 0; vertex < vertexClusters.length; vertex += 1) {
    const offset = vertex * 3;
    const x = positions[offset];
    const y = positions[offset + 1];
    const z = positions[offset + 2];
    const key = clusterKey(x, y, z, bounds, cellSize, cellsX, cellsY);
    let cluster = clusterByCell.get(key);
    if (cluster === undefined) {
      cluster = sumsX.length;
      clusterByCell.set(key, cluster);
      sumsX.push(0);
      sumsY.push(0);
      sumsZ.push(0);
      counts.push(0);
    }
    sumsX[cluster] += x;
    sumsY[cluster] += y;
    sumsZ[cluster] += z;
    counts[cluster] += 1;
    vertexClusters[vertex] = cluster;
  }

  const centers = new Float32Array(sumsX.length * 3);
  for (let cluster = 0; cluster < sumsX.length; cluster += 1) {
    const offset = cluster * 3;
    const count = Math.max(1, counts[cluster]);
    centers[offset] = sumsX[cluster] / count;
    centers[offset + 1] = sumsY[cluster] / count;
    centers[offset + 2] = sumsZ[cluster] / count;
  }

  const triangleCount = Math.floor(vertexClusters.length / 3);
  const clusterFaces = new Int32Array(triangleCount * 3);
  const uniqueFaces = new Set();
  let faceCount = 0;
  const minAreaSquared = Math.max(1e-18, (cellSize ** 4) * 1e-8);
  for (let triangle = 0; triangle < triangleCount; triangle += 1) {
    const sourceOffset = triangle * 3;
    const a = vertexClusters[sourceOffset];
    const b = vertexClusters[sourceOffset + 1];
    const c = vertexClusters[sourceOffset + 2];
    if (a === b || b === c || a === c) continue;

    const faceKey = sortedFaceKey(a, b, c);
    if (uniqueFaces.has(faceKey)) continue;
    const ao = a * 3;
    const bo = b * 3;
    const co = c * 3;
    const abx = centers[bo] - centers[ao];
    const aby = centers[bo + 1] - centers[ao + 1];
    const abz = centers[bo + 2] - centers[ao + 2];
    const acx = centers[co] - centers[ao];
    const acy = centers[co + 1] - centers[ao + 1];
    const acz = centers[co + 2] - centers[ao + 2];
    const crossX = (aby * acz) - (abz * acy);
    const crossY = (abz * acx) - (abx * acz);
    const crossZ = (abx * acy) - (aby * acx);
    const areaSquared = (crossX * crossX) + (crossY * crossY) + (crossZ * crossZ);
    if (areaSquared <= minAreaSquared) continue;

    uniqueFaces.add(faceKey);
    const targetOffset = faceCount * 3;
    clusterFaces[targetOffset] = a;
    clusterFaces[targetOffset + 1] = b;
    clusterFaces[targetOffset + 2] = c;
    faceCount += 1;
  }

  const output = new Float32Array(faceCount * 9);
  for (let face = 0; face < faceCount; face += 1) {
    const faceOffset = face * 3;
    const outputOffset = face * 9;
    for (let vertex = 0; vertex < 3; vertex += 1) {
      const centerOffset = clusterFaces[faceOffset + vertex] * 3;
      const targetOffset = outputOffset + (vertex * 3);
      output[targetOffset] = centers[centerOffset];
      output[targetOffset + 1] = centers[centerOffset + 1];
      output[targetOffset + 2] = centers[centerOffset + 2];
    }
  }
  return output;
}

function simplifySurface(positions, bounds, targetTriangles) {
  const triangleCount = Math.floor(positions.length / 9);
  const target = Math.max(12, Number(targetTriangles) || triangleCount);
  if (triangleCount <= target) return positions;

  const dimensions = bounds.max.map((value, axis) => Math.max(0, value - bounds.min[axis]));
  const maxDimension = Math.max(...dimensions, 0.001);
  const averageEdge = Math.max(averageTriangleEdge(positions), maxDimension / 10000);
  let cellSize = averageEdge * Math.sqrt(triangleCount / target) * 0.9;
  let best = null;

  for (let attempt = 0; attempt < 4; attempt += 1) {
    const candidate = clusterGeometry(positions, bounds, cellSize);
    const candidateTriangles = Math.floor(candidate.length / 9);
    if (!best || Math.abs(target - candidateTriangles) < Math.abs(target - (best.length / 9))) {
      best = candidate;
    }
    if (candidateTriangles <= target && candidateTriangles >= target * 0.55) return candidate;
    if (candidateTriangles <= 0) {
      cellSize *= 0.5;
      continue;
    }
    const adjustment = Math.sqrt(candidateTriangles / target);
    cellSize *= Math.max(0.55, Math.min(1.8, adjustment));
  }

  if (best && (best.length / 9) <= target) return best;
  let fallback = best;
  for (let attempt = 0; attempt < 5; attempt += 1) {
    cellSize *= 1.22;
    fallback = clusterGeometry(positions, bounds, cellSize);
    if ((fallback.length / 9) <= target) return fallback;
  }
  return fallback || new Float32Array();
}

function flatNormals(positions) {
  const normals = new Float32Array(positions.length);
  for (let offset = 0; offset + 8 < positions.length; offset += 9) {
    const abx = positions[offset + 3] - positions[offset];
    const aby = positions[offset + 4] - positions[offset + 1];
    const abz = positions[offset + 5] - positions[offset + 2];
    const acx = positions[offset + 6] - positions[offset];
    const acy = positions[offset + 7] - positions[offset + 1];
    const acz = positions[offset + 8] - positions[offset + 2];
    let nx = (aby * acz) - (abz * acy);
    let ny = (abz * acx) - (abx * acz);
    let nz = (abx * acy) - (aby * acx);
    const length = Math.hypot(nx, ny, nz) || 1;
    nx /= length;
    ny /= length;
    nz /= length;
    for (let vertex = 0; vertex < 3; vertex += 1) {
      const normalOffset = offset + (vertex * 3);
      normals[normalOffset] = nx;
      normals[normalOffset + 1] = ny;
      normals[normalOffset + 2] = nz;
    }
  }
  return normals;
}

function binaryFromPositions(positions) {
  const triangleCount = Math.floor(positions.length / 9);
  const buffer = new ArrayBuffer(84 + (triangleCount * 50));
  const bytes = new Uint8Array(buffer);
  const view = new DataView(buffer);
  new TextEncoder().encodeInto('Nichoir surface-preserving STL preview', bytes.subarray(0, 80));
  view.setUint32(80, triangleCount, true);
  for (let triangle = 0; triangle < triangleCount; triangle += 1) {
    const sourceBase = triangle * 9;
    const targetBase = 84 + (triangle * 50) + 12;
    for (let coordinate = 0; coordinate < 9; coordinate += 1) {
      view.setFloat32(targetBase + (coordinate * 4), positions[sourceBase + coordinate], true);
    }
  }
  return buffer;
}

function bytesToHex(bytes) {
  return Array.from(bytes)
    .map((byte) => byte.toString(16).padStart(2, '0'))
    .join('');
}

self.addEventListener('message', async (event) => {
  const {
    id,
    buffer,
    maxTriangles,
    uploadPreviewTriangles,
    scenePreviewTriangles,
    interactionPreviewTriangles,
  } = event.data || {};
  try {
    if (!(buffer instanceof ArrayBuffer) || !buffer.byteLength) throw new Error('stl_empty');
    const bytes = new Uint8Array(buffer);
    const parsed = parseBinary(bytes, maxTriangles) || parseAscii(bytes, maxTriangles);
    if (!parsed) throw new Error('stl_geometry_invalid');

    const uploadPositions = simplifySurface(
      parsed.positions,
      parsed.bounds,
      uploadPreviewTriangles
    );
    const scenePositions = simplifySurface(
      uploadPositions,
      parsed.bounds,
      scenePreviewTriangles
    );
    const interactionPositions = simplifySurface(
      scenePositions,
      parsed.bounds,
      interactionPreviewTriangles
    );
    const normals = flatNormals(uploadPositions);
    const previewBuffer = binaryFromPositions(scenePositions);
    const interactionPreviewBuffer = binaryFromPositions(interactionPositions);
    const digest = await crypto.subtle.digest('SHA-256', buffer);
    self.postMessage({
      id,
      ok: true,
      fullBuffer: buffer,
      positionsBuffer: uploadPositions.buffer,
      normalsBuffer: normals.buffer,
      previewBuffer,
      interactionPreviewBuffer,
      triangleCount: parsed.triangleCount,
      previewTriangleCount: Math.floor(uploadPositions.length / 9),
      sceneTriangleCount: Math.floor(scenePositions.length / 9),
      interactionTriangleCount: Math.floor(interactionPositions.length / 9),
      min: parsed.bounds.min,
      max: parsed.bounds.max,
      sourceHash: bytesToHex(new Uint8Array(digest)),
    }, [
      buffer,
      uploadPositions.buffer,
      normals.buffer,
      previewBuffer,
      interactionPreviewBuffer,
    ]);
  } catch (error) {
    self.postMessage({ id, ok: false, error: error?.message || String(error), fullBuffer: buffer },
      buffer instanceof ArrayBuffer ? [buffer] : []);
  }
});
