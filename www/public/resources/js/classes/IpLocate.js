class IpLocate {
    /**
     *  Locate an IP address using the ip-api.com API (requested by the server, which caches the results)
     *  ajaxRequest() is not used as it stores the response in a global variable, which would be overwritten by the other
     *  locate requests running at the same time
     *  @param {string} ip - The IP address to locate
     *  @returns {Promise} - A promise that resolves with the location data or rejects with an error message
     */
    async locate(ip)
    {
        return new Promise((resolve, reject) => {
            $.ajax({
                type: "POST",
                url: "/ajax/controller.php",
                data: {
                    sourceUrl: window.location.href,
                    sourceUri: window.location.pathname,
                    controller: 'general',
                    action: 'locate-ip',
                    ip: ip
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

                    reject('Failed to retrieve location for this IP address: ' + errorMsg);
                },
            });
        });
    }

    /**
     * Locate an IP address and replace the DOM elements with the results
     * @param {} srcElements
     */
    locateReplace(srcElements)
    {
        /**
         *  Save the context of 'this' to use inside the callback
         *  This is necessary because 'this' will refer to the current element in the context of the callback function.
         */
        const self = this;

        $(srcElements).each(function () {
            const ip = $(this).attr('ip');

            /**
             *  Locate ip and get results
             */
            self.locate(ip).then((result) => {
                /**
                 *  Replace values in the DOM
                 */
                const country = result.country ? result.country : 'Unknown Country';
                const countryCode = result.countryCode ? result.countryCode : 'Unknown Country Code';
                const region = result.region ? result.region : 'Unknown Region';
                const regionName = result.regionName ? result.regionName : 'Unknown Region Name';
                const city = result.city ? result.city : 'Unknown City';
                const zip = result.zip ? result.zip : 'Unknown Zip';
                const lat = result.lat ? result.lat : 'Unknown Latitude';
                const lon = result.lon ? result.lon : 'Unknown Longitude';
                const timezone = result.timezone ? result.timezone : 'Unknown Timezone';
                const isp = result.isp ? result.isp : 'Unknown ISP';
                const org = result.org ? result.org : 'Unknown Organization';
                const as = result.as ? result.as : 'Unknown AS';

                /**
                 *  Replace values in the DOM
                 */
                $(this).find('.ip-location-country').text(country);
                $(this).find('.ip-location-country-code').text(countryCode);
                $(this).find('.ip-location-region').text(region);
                $(this).find('.ip-location-region-name').text(regionName);
                $(this).find('.ip-location-city').text(city);
                $(this).find('.ip-location-zip').text(zip);
                $(this).find('.ip-location-lat').text(lat);
                $(this).find('.ip-location-lon').text(lon);
                $(this).find('.ip-location-timezone').text(timezone);
                $(this).find('.ip-location-isp').text(isp);
                $(this).find('.ip-location-org').text(org);
                $(this).find('.ip-location-as').text(as);

                /**
                 *  Replace the flag image
                 *  Check if an asset with the country code exists
                 */
                $.get('/assets/icons/flags/' + countryCode.toLowerCase() + '.png')
                    .done(function () {
                        $(this).find('.ip-location-flag').html('<img class="country-flag-icon" src="/assets/icons/flags/' + countryCode.toLowerCase() + '.png" />');
                    }.bind(this));
            }).catch((error) => {
                /**
                 *  Print error message
                 */
                // The title is set with attr() as the error message comes from the server and is not HTML escaped
                $(this).empty().append($('<img>').attr({ src: '/assets/icons/error.svg', class: 'icon-np', title: error }));
            });
        });
    }
}
