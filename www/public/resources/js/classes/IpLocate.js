class IpLocate {
    /**
     *  Locate several IP addresses using the ip-api.com API (requested by the server, which caches the results)
     *  ajaxRequest() is not used as it stores the response in a global variable, which would be overwritten by the other
     *  locate requests running at the same time
     *  @param {string[]} ips - The IP addresses to locate (100 at most)
     *  @returns {Promise} - A promise that resolves with the location data of each IP address (indexed by IP address) or rejects with an error message
     */
    async locate(ips)
    {
        return new Promise((resolve, reject) => {
            $.ajax({
                type: "POST",
                url: "/ajax/controller.php",
                data: {
                    sourceUrl: window.location.href,
                    sourceUri: window.location.pathname,
                    controller: 'general',
                    action: 'locate-ips',
                    ips: ips
                },
                dataType: "json",
                success: function (data) {
                    resolve(data.message);
                },
                error: function (jqXHR, textStatus, thrownError) {
                    let errorMsg = thrownError || textStatus || 'Unknown error';

                    // Use the error message returned by the server, if any
                    try {
                        errorMsg = JSON.parse(jqXHR.responseText).message || errorMsg;
                    } catch (e) {
                        // The response is not JSON, keep the HTTP error
                    }

                    reject('Failed to retrieve IP addresses location: ' + errorMsg);
                },
            });
        });
    }

    /**
     * Locate IP addresses and replace the DOM elements with the results
     * All the IP addresses are located with a single request, elements already located (or being located) are ignored
     * @param {} srcElements
     */
    locateReplace(srcElements)
    {
        const elements = $(srcElements).not('[located]').attr('located', '');
        const ips = [...new Set(elements.map((i, element) => $(element).attr('ip')).get())];

        if (!ips.length) {
            return;
        }

        this.locate(ips).then((results) => {
            elements.each((i, element) => {
                const result = results[$(element).attr('ip')];

                if (result?.status === 'success') {
                    this.replace(element, result);
                } else {
                    this.printError(element, 'Failed to retrieve location for this IP address: ' + (result?.message || 'Unknown error'));
                }
            });
        }).catch((error) => {
            elements.each((i, element) => this.printError(element, error));
        });
    }

    /**
     * Replace a DOM element with the location of its IP address
     * @param {Element} element
     * @param {Object} result - Location data
     */
    replace(element, result)
    {
        /**
         *  Replace values in the DOM
         */
        $(element).find('.ip-location-country').text(result.country || 'Unknown Country');
        $(element).find('.ip-location-country-code').text(result.countryCode || 'Unknown Country Code');
        $(element).find('.ip-location-region').text(result.region || 'Unknown Region');
        $(element).find('.ip-location-region-name').text(result.regionName || 'Unknown Region Name');
        $(element).find('.ip-location-city').text(result.city || 'Unknown City');
        $(element).find('.ip-location-zip').text(result.zip || 'Unknown Zip');
        $(element).find('.ip-location-lat').text(result.lat || 'Unknown Latitude');
        $(element).find('.ip-location-lon').text(result.lon || 'Unknown Longitude');
        $(element).find('.ip-location-timezone').text(result.timezone || 'Unknown Timezone');
        $(element).find('.ip-location-isp').text(result.isp || 'Unknown ISP');
        $(element).find('.ip-location-org').text(result.org || 'Unknown Organization');
        $(element).find('.ip-location-as').text(result.as || 'Unknown AS');

        /**
         *  Replace the flag image, there may be no flag for this country
         */
        const flag = $(element).find('.ip-location-flag').empty();

        if (result.countryCode) {
            $('<img>').on('error', function () {
                $(this).remove();
            }).attr({ src: '/assets/icons/flags/' + result.countryCode.toLowerCase() + '.png', class: 'country-flag-icon' }).appendTo(flag);
        }
    }

    /**
     * Replace a DOM element with an error icon
     * @param {Element} element
     * @param {string} error
     */
    printError(element, error)
    {
        // The title is set with attr() as the error message comes from the server and is not HTML escaped
        $(element).empty().append($('<img>').attr({ src: '/assets/icons/error.svg', class: 'icon-np', title: error }));
    }
}
