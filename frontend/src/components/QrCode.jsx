export default function QrCode({ drawing, label }) {
  const { size, path } = drawing;

  return (
    <svg className="print-qr" role="img" aria-label={label} viewBox={`0 0 ${size} ${size}`} shapeRendering="crispEdges">
      <rect width={size} height={size} fill="white" />
      <path d={path} fill="black" />
    </svg>
  );
}
