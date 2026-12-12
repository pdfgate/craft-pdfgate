/* PDFGate for Craft CMS, control panel script. */
(function () {
  if (typeof Craft === 'undefined' || Craft.PdfGate) {
    return;
  }

  function filenameFrom(disposition, fallback) {
    var match = /filename="([^"]*)"/.exec(disposition || '');

    return match && match[1] ? match[1] : fallback;
  }

  function save(blob, filename) {
    var link = document.createElement('a');
    link.href = window.URL.createObjectURL(blob);
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    window.setTimeout(function () {
      window.URL.revokeObjectURL(link.href);
    }, 1000);
  }

  // A failed export answers with JSON, but the request asked for a blob.
  function messageFrom(error) {
    var fallback = Craft.t('pdfgate', 'The PDF could not be generated.');
    var data = error && error.response ? error.response.data : null;

    if (!data || typeof data.text !== 'function') {
      return Promise.resolve((data && data.message) || fallback);
    }

    return data.text().then(function (text) {
      try {
        return JSON.parse(text).message || fallback;
      } catch (e) {
        return fallback;
      }
    });
  }

  Craft.PdfGate = {
    exporting: false,

    /**
     * Downloads the entries as one PDF, or as a zip of PDFs.
     */
    exportEntries: function (entryIds, siteId) {
      var self = this;

      if (self.exporting || !entryIds || !entryIds.length) {
        return;
      }

      self.exporting = true;
      Craft.cp.displayNotice(Craft.t('pdfgate', 'Generating the PDF…'));

      Craft.sendActionRequest('POST', 'pdfgate/entries/export', {
        data: {entryIds: entryIds, siteId: siteId || null},
        responseType: 'blob',
      })
        .then(function (response) {
          var fallback = entryIds.length > 1 ? 'entries.zip' : 'entry.pdf';
          save(response.data, filenameFrom(response.headers['content-disposition'], fallback));
        })
        .catch(function (error) {
          messageFrom(error).then(function (message) {
            Craft.cp.displayError(message);
          });
        })
        .finally(function () {
          self.exporting = false;
        });
    },

    /**
     * Opens the dialog of an asset action and refreshes the asset index when it is done.
     */
    openAssetDialog: function (operation, assetIds, elementIndex) {
      if (!assetIds || !assetIds.length) {
        return;
      }

      new Craft.CpModal('pdfgate/assets/form', {
        params: {operation: operation, assetIds: assetIds},
        onSubmit: function () {
          if (elementIndex) {
            elementIndex.updateElements();
          }
        },
      });
    },
  };
})();
