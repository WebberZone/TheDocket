import unittest

from worker import browser_proxy_options, valid_job


class JobValidationTest(unittest.TestCase):
    def test_browser_uses_the_proxy_for_loopback_and_disables_direct_udp(self) -> None:
        options = browser_proxy_options("http://egress-proxy:3128")

        self.assertEqual({"server": "http://egress-proxy:3128", "bypass": ""}, options["proxy"])
        self.assertIn("--proxy-bypass-list=<-loopback>", options["args"])
        self.assertIn("--disable-quic", options["args"])
        self.assertIn("--force-webrtc-ip-handling-policy=disable_non_proxied_udp", options["args"])

    def test_job_requires_a_valid_uuid_and_web_url_on_standard_ports(self) -> None:
        job_id = "4b85d448-2d1d-4ca9-a72c-5e340289a243"
        payload = {"id": job_id, "url": "https://example.com/article", "created_at": 1}

        self.assertEqual((job_id, payload["url"]), valid_job(payload, f"{job_id}.json"))

        for url in ["file:///etc/passwd", "https://example.com:8443/", "http://user@example.com/", "https://example.com/\x00"]:
            with self.subTest(url=url):
                self.assertIsNone(valid_job({**payload, "url": url}, f"{job_id}.json"))

    def test_job_filename_must_match_the_payload_id(self) -> None:
        payload = {"id": "4b85d448-2d1d-4ca9-a72c-5e340289a243", "url": "https://example.com/", "created_at": 1}

        self.assertIsNone(valid_job(payload, "other.json"))
        self.assertIsNone(valid_job({**payload, "unexpected": True}, "4b85d448-2d1d-4ca9-a72c-5e340289a243.json"))


if __name__ == "__main__":
    unittest.main()
