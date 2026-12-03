(function () {
    var link = document.getElementById('ecard-download');
    var label = link && link.querySelector('.download-label');
    var hint = document.querySelector('.hint');
    var original = label ? label.textContent : '';

    if (!link || !label) {
        return;
    }

    function inlineMarkup() {
        var svg = document.querySelector('.ecard svg');
        if (!svg) {
            return null;
        }
        var clone = svg.cloneNode(true);
        clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        return new XMLSerializer().serializeToString(clone);
    }

    function loadImage(markup) {
        return new Promise(function (resolve, reject) {
            var blob = new Blob([markup], { type: 'image/svg+xml;charset=utf-8' });
            var url = URL.createObjectURL(blob);
            var image = new Image();
            image.onload = function () {
                URL.revokeObjectURL(url);
                resolve(image);
            };
            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('render'));
            };
            image.src = url;
        });
    }

    function toPng(image) {
        return new Promise(function (resolve, reject) {
            var naturalWidth = image.naturalWidth || 480;
            var naturalHeight = image.naturalHeight || 680;
            // Built-in layouts render crisply at 2×; uploads save at their native
            // size, shrinking only past 2400 px so mobile canvases stay safe.
            var longSide = Math.max(naturalWidth, naturalHeight);
            var scale = longSide < 960 ? 2 : Math.min(1, 2400 / longSide);
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(naturalWidth * scale);
            canvas.height = Math.round(naturalHeight * scale);
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);

            var dataUrl = null;
            try {
                dataUrl = canvas.toDataURL('image/png');
            } catch (error) {
                dataUrl = null;
            }
            if (dataUrl && dataUrl.indexOf('data:image/png') === 0) {
                resolve(dataUrl);
                return;
            }

            if (!canvas.toBlob) {
                reject(new Error('canvas'));
                return;
            }
            canvas.toBlob(function (png) {
                if (!png) {
                    reject(new Error('encode'));
                    return;
                }
                var reader = new FileReader();
                reader.onload = function () { resolve(reader.result); };
                reader.onerror = function () { reject(new Error('read')); };
                reader.readAsDataURL(png);
            }, 'image/png');
        });
    }

    function save(dataUrl) {
        var download = document.createElement('a');
        download.href = dataUrl;
        download.download = link.dataset.filename || 'fahari-invitation.png';
        download.rel = 'noopener';
        document.body.appendChild(download);
        download.click();
        download.remove();
    }

    link.addEventListener('click', async function (event) {
        if (link.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            return;
        }

        event.preventDefault();
        link.setAttribute('aria-busy', 'true');
        label.textContent = 'Preparing PNG…';

        try {
            var markup = inlineMarkup();
            if (!markup) {
                var response = await fetch(link.dataset.svgUrl, { headers: { Accept: 'image/svg+xml' } });
                if (!response.ok) {
                    throw new Error('e-card unavailable');
                }
                markup = await response.text();
            }

            var image;
            try {
                image = await loadImage(markup);
            } catch (fontFailure) {
                // Some mobile browsers refuse SVG images with embedded webfonts; retry with the same layout but system fonts so the guest still gets a PNG.
                image = await loadImage(markup.replace(/<style[\s\S]*?<\/style>/gi, ''));
            }

            save(await toPng(image));
        } catch (error) {
            if (hint) {
                hint.textContent = 'The PNG could not be prepared automatically. Please take a screenshot of the card, or open this page again and tap download.';
            }
        } finally {
            link.removeAttribute('aria-busy');
            label.textContent = original;
        }
    });
})();