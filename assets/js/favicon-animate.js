(function () {
  var link = document.querySelector("link[rel='icon']") || document.createElement('link');
  link.rel = 'icon';
  link.type = 'image/png';
  if (!link.parentNode) document.head.appendChild(link);

  var size = 64;
  var canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  var ctx = canvas.getContext('2d');

  var frame = 0;
  var totalFrames = 24;

  function drawFrame() {
    var t = (frame / totalFrames) * Math.PI * 2;
    var pulse = 1 + Math.sin(t) * 0.08;
    var rotate = Math.sin(t) * 0.18;

    ctx.clearRect(0, 0, size, size);

    var grad = ctx.createLinearGradient(0, 0, size, size);
    grad.addColorStop(0, '#ff7a4d');
    grad.addColorStop(1, '#e8491d');

    ctx.save();
    ctx.translate(size / 2, size / 2);
    ctx.scale(pulse, pulse);
    ctx.translate(-size / 2, -size / 2);

    ctx.beginPath();
    ctx.arc(size / 2, size / 2, 30, 0, Math.PI * 2);
    ctx.fillStyle = grad;
    ctx.fill();
    ctx.restore();

    ctx.save();
    ctx.translate(size / 2, size / 2);
    ctx.rotate(rotate);
    ctx.translate(-size / 2, -size / 2);
    ctx.fillStyle = '#ffffff';

    ctx.save();
    ctx.translate(22, 0);
    ctx.fillRect(-1.5, 10, 3, 14);
    ctx.beginPath();
    ctx.moveTo(-1.5, 24);
    ctx.quadraticCurveTo(-3.5, 26, -3.5, 30.8);
    ctx.lineTo(3.5, 30.8);
    ctx.quadraticCurveTo(3.5, 26, 1.5, 24);
    ctx.closePath();
    ctx.fill();
    ctx.fillRect(-2.5, 36, 5, 15);
    ctx.restore();

    ctx.save();
    ctx.translate(42, 0);
    ctx.beginPath();
    ctx.moveTo(-3, 10);
    ctx.quadraticCurveTo(-7, 20, -3, 26);
    ctx.lineTo(-1, 51);
    ctx.lineTo(1, 51);
    ctx.lineTo(3, 26);
    ctx.quadraticCurveTo(7, 20, 3, 10);
    ctx.closePath();
    ctx.fill();
    ctx.restore();

    ctx.restore();

    link.href = canvas.toDataURL('image/png');
    frame = (frame + 1) % totalFrames;
  }

  drawFrame();
  setInterval(drawFrame, 90);
})();
