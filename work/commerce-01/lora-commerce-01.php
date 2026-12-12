<?php
/** LORA-COMMERCE-01 — staging-only pilot installer. Do not install before GA baseline QA. */
const LRC_BASE = 'https://loraleya.ru/test';
const LRC_OPTION = 'lora_commerce_01_pilot';
const LRC_LOCK = 'lora_commerce_01_install_lock';
const LRC_MARKER = 'LORA-COMMERCE-01';
const LRC_MODULE = 'lora-ready-commerce-01.php';
const LRC_MODULE_SHA = 'cfd940db68ada06cdd0da4705e9d97f79cb299e96fc79fae3b868c2070d725c8';
const LRC_MODULE_B64 = 'PD9waHAKLyoqCiAqIFBsdWdpbiBOYW1lOiBMb3JhTGV5YSByZWFkeSBjdXJ0YWlucyBwaWxvdCAoc3RhZ2luZyBvbmx5KQogKiBEZXNjcmlwdGlvbjogTE9SQS1DT01NRVJDRS0wMTsgV29vQ29tbWVyY2UgdmFyaWFibGUgcHJvZHVjdHMsIG5vIGN1c3RvbSBzdG9jayBsZWRnZXIuCiAqIFZlcnNpb246IDEuMC4wCiAqLwpkZWZpbmVkKCdBQlNQQVRIJykgfHwgZXhpdDsKaWYgKHJ0cmltKGhvbWVfdXJsKCcvJyksICcvJykgIT09ICdodHRwczovL2xvcmFsZXlhLnJ1L3Rlc3QnIHx8IHJ0cmltKHNpdGVfdXJsKCcvJyksICcvJykgIT09ICdodHRwczovL2xvcmFsZXlhLnJ1L3Rlc3QnKSByZXR1cm47CmNvbnN0IExMUl9PUFRJT04gPSAnbG9yYV9jb21tZXJjZV8wMV9waWxvdCc7CmNvbnN0IExMUl9NQVJLRVIgPSAnTE9SQS1DT01NRVJDRS0wMSc7CmZ1bmN0aW9uIGxscl9zdGF0ZSgpIHsgJHMgPSBnZXRfb3B0aW9uKExMUl9PUFRJT04sIFtdKTsgcmV0dXJuIGlzX2FycmF5KCRzKSA/ICRzIDogW107IH0KZnVuY3Rpb24gbGxyX3J1bm5pbmcoKSB7IHJldHVybiAobGxyX3N0YXRlKClbJ3N0YXR1cyddID8/ICcnKSA9PT0gJ2luc3RhbGxlZCc7IH0KZnVuY3Rpb24gbGxyX2lkcygpIHsgJHMgPSBsbHJfc3RhdGUoKTsgcmV0dXJuIGFycmF5X21hcCgnaW50dmFsJywgaXNfYXJyYXkoJHNbJ3ZhcmlhdGlvbnMnXSA/PyBudWxsKSA/ICRzWyd2YXJpYXRpb25zJ10gOiBbXSk7IH0KZnVuY3Rpb24gbGxyX3BhcmVudHMoKSB7ICRzID0gbGxyX3N0YXRlKCk7IHJldHVybiBhcnJheV9tYXAoJ2ludHZhbCcsIGlzX2FycmF5KCRzWydwcm9kdWN0cyddID8/IG51bGwpID8gJHNbJ3Byb2R1Y3RzJ10gOiBbXSk7IH0KZnVuY3Rpb24gbGxyX3F0eSgkcmF3LCAkYWxsb3dfemVybyA9IGZhbHNlKSB7CiAgICBpZiAoIWlzX3N0cmluZygkcmF3KSAmJiAhaXNfaW50KCRyYXcpKSByZXR1cm4gbnVsbDsKICAgICRyYXcgPSAoc3RyaW5nKSAkcmF3OwogICAgaWYgKCRhbGxvd196ZXJvICYmICRyYXcgPT09ICcwJykgcmV0dXJuIDA7CiAgICByZXR1cm4gcHJlZ19tYXRjaCgnL15bMS05XVswLTldezAsMn0kL0QnLCAkcmF3KSA/IChpbnQpICRyYXcgOiBudWxsOwp9CmZ1bmN0aW9uIGxscl9wb3N0KCRrZXkpIHsgcmV0dXJuIGlzc2V0KCRfUE9TVFska2V5XSkgJiYgaXNfc2NhbGFyKCRfUE9TVFska2V5XSkgPyB3cF91bnNsYXNoKChzdHJpbmcpICRfUE9TVFska2V5XSkgOiAnJzsgfQpmdW5jdGlvbiBsbHJfdmFyaWF0aW9uKCRpZCkgewogICAgaWYgKCFmdW5jdGlvbl9leGlzdHMoJ3djX2dldF9wcm9kdWN0JykgfHwgIWluX2FycmF5KChpbnQpICRpZCwgbGxyX2lkcygpLCB0cnVlKSkgcmV0dXJuIG51bGw7CiAgICAkdiA9IHdjX2dldF9wcm9kdWN0KChpbnQpICRpZCk7CiAgICBpZiAoISR2IGluc3RhbmNlb2YgV0NfUHJvZHVjdF9WYXJpYXRpb24gfHwgIWluX2FycmF5KChpbnQpICR2LT5nZXRfcGFyZW50X2lkKCksIGxscl9wYXJlbnRzKCksIHRydWUpIHx8ICR2LT5nZXRfbWV0YSgnX2xvcmFfcmVhZHlfcGlsb3QnKSAhPT0gTExSX01BUktFUikgcmV0dXJuIG51bGw7CiAgICAkcCA9IHdjX2dldF9wcm9kdWN0KCR2LT5nZXRfcGFyZW50X2lkKCkpOwogICAgaWYgKCEkcCBpbnN0YW5jZW9mIFdDX1Byb2R1Y3RfVmFyaWFibGUgfHwgJHAtPmdldF9tZXRhKCdfbG9yYV9yZWFkeV9waWxvdCcpICE9PSBMTFJfTUFSS0VSKSByZXR1cm4gbnVsbDsKICAgIHJldHVybiAkdjsKfQpmdW5jdGlvbiBsbHJfY2FydCgpIHsKICAgIGlmICghZnVuY3Rpb25fZXhpc3RzKCdXQycpKSByZXR1cm4gbnVsbDsKICAgIGlmICghV0MoKS0+Y2FydCAmJiBmdW5jdGlvbl9leGlzdHMoJ3djX2xvYWRfY2FydCcpKSB3Y19sb2FkX2NhcnQoKTsKICAgIHJldHVybiBXQygpLT5jYXJ0Owp9CmZ1bmN0aW9uIGxscl9zdG9ja19jb25maWcoJHYpIHsKICAgIHJldHVybiBnZXRfb3B0aW9uKCd3b29jb21tZXJjZV9tYW5hZ2Vfc3RvY2snKSA9PT0gJ3llcycgJiYgJHYtPmdldF9tYW5hZ2Vfc3RvY2soKSA9PT0gdHJ1ZSAmJgogICAgICAgIChpbnQpICR2LT5nZXRfc3RvY2tfbWFuYWdlZF9ieV9pZCgpID09PSAoaW50KSAkdi0+Z2V0X2lkKCkgJiYgJHYtPmdldF9iYWNrb3JkZXJzKCkgPT09ICdubycgJiYgJHYtPmdldF9zdG9ja19xdWFudGl0eSgpICE9PSBudWxsOwp9CmZ1bmN0aW9uIGxscl9hdmFpbGFibGUoJHYsICRjYXJ0LCAkZXhjbHVkZV9rZXkgPSAnJykgewogICAgaWYgKCFsbHJfc3RvY2tfY29uZmlnKCR2KSkgcmV0dXJuIDA7CiAgICAkc3RvY2sgPSBtYXgoMCwgKGludCkgJHYtPmdldF9zdG9ja19xdWFudGl0eSgpKTsKICAgICRoZWxkID0gZnVuY3Rpb25fZXhpc3RzKCd3Y19nZXRfaGVsZF9zdG9ja19xdWFudGl0eScpID8gbWF4KDAsIChpbnQpIHdjX2dldF9oZWxkX3N0b2NrX3F1YW50aXR5KCR2KSkgOiAwOwogICAgJHVzZWQgPSAwOwogICAgaWYgKCRjYXJ0KSBmb3JlYWNoICgkY2FydC0+Z2V0X2NhcnQoKSBhcyAka2V5ID0+ICRsaW5lKSB7CiAgICAgICAgaWYgKCRrZXkgPT09ICRleGNsdWRlX2tleSkgY29udGludWU7CiAgICAgICAgJHByb2R1Y3QgPSAkbGluZVsnZGF0YSddID8/IG51bGw7CiAgICAgICAgaWYgKCRwcm9kdWN0IGluc3RhbmNlb2YgV0NfUHJvZHVjdCAmJiAoaW50KSAkcHJvZHVjdC0+Z2V0X3N0b2NrX21hbmFnZWRfYnlfaWQoKSA9PT0gKGludCkgJHYtPmdldF9pZCgpKSAkdXNlZCArPSBtYXgoMCwgKGludCkgJGxpbmVbJ3F1YW50aXR5J10pOwogICAgfQogICAgcmV0dXJuIG1heCgwLCAkc3RvY2sgLSAkaGVsZCAtICR1c2VkKTsKfQpmdW5jdGlvbiBsbHJfcXVvdGUoJHYsICRjYXJ0KSB7CiAgICAkcCA9IHdjX2dldF9wcm9kdWN0KCR2LT5nZXRfcGFyZW50X2lkKCkpOwogICAgJHZhbGlkID0gbGxyX3N0b2NrX2NvbmZpZygkdik7CiAgICAkc3RvY2sgPSAkdmFsaWQgPyBtYXgoMCwgKGludCkgJHYtPmdldF9zdG9ja19xdWFudGl0eSgpKSA6IDA7CiAgICAkcHVyY2hhc2FibGUgPSAkdmFsaWQgJiYgJHAgJiYgJHAtPmdldF9zdGF0dXMoKSA9PT0gJ3B1Ymxpc2gnICYmICR2LT5nZXRfc3RhdHVzKCkgPT09ICdwdWJsaXNoJyAmJiAkdi0+aXNfcHVyY2hhc2FibGUoKSAmJiAkdi0+aXNfaW5fc3RvY2soKSAmJiAhJHYtPmlzX3NvbGRfaW5kaXZpZHVhbGx5KCk7CiAgICAkcHJpY2UgPSAkdi0+Z2V0X3ByaWNlKCkgPT09ICcnID8gJ9Cm0LXQvdCwINC90LUg0YPQutCw0LfQsNC90LAnIDogaHRtbF9lbnRpdHlfZGVjb2RlKHdwX3N0cmlwX2FsbF90YWdzKHdjX3ByaWNlKHdjX2dldF9wcmljZV90b19kaXNwbGF5KCR2KSkpLCBFTlRfUVVPVEVTIHwgRU5UX0hUTUw1LCAnVVRGLTgnKTsKICAgIHJldHVybiBbJ2lkJyA9PiAkdi0+Z2V0X2lkKCksICdwcmljZScgPT4gJHByaWNlLCAnc3RvY2snID0+ICRzdG9jaywgJ2F2YWlsYWJsZScgPT4gJHB1cmNoYXNhYmxlID8gbGxyX2F2YWlsYWJsZSgkdiwgJGNhcnQpIDogMCwgJ3B1cmNoYXNhYmxlJyA9PiAoYm9vbCkgJHB1cmNoYXNhYmxlXTsKfQpmdW5jdGlvbiBsbHJfZmFpbCgkbWVzc2FnZSwgJHN0YXR1cyA9IDQwMCwgJHF1b3RlID0gbnVsbCkgeyB3cF9zZW5kX2pzb25fZXJyb3IoWydtZXNzYWdlJyA9PiAkbWVzc2FnZSwgJ3F1b3RlJyA9PiAkcXVvdGVdLCAkc3RhdHVzKTsgfQpmdW5jdGlvbiBsbHJfYXV0aCgkbm9uY2VfYWN0aW9uID0gJ2xvcmFfcmVhZHlfMDEnKSB7CiAgICBpZiAoKCRfU0VSVkVSWydSRVFVRVNUX01FVEhPRCddID8/ICcnKSAhPT0gJ1BPU1QnKSBsbHJfZmFpbCgn0KLRgNC10LHRg9C10YLRgdGPIFBPU1QuJywgNDA1KTsKICAgIGlmICghY2hlY2tfYWpheF9yZWZlcmVyKCRub25jZV9hY3Rpb24sICdub25jZScsIGZhbHNlKSkgbGxyX2ZhaWwoJ9Ce0LHQvdC+0LLQuNGC0LUg0YHRgtGA0LDQvdC40YbRgyDQuCDQv9C+0LLRgtC+0YDQuNGC0LUuJywgNDAzKTsKICAgIGlmICghbGxyX3J1bm5pbmcoKSkgbGxyX2ZhaWwoJ9Cf0L7QutGD0L/QutCwINCz0L7RgtC+0LLRi9GFINC40LfQtNC10LvQuNC5INCy0YDQtdC80LXQvdC90L4g0L3QtdC00L7RgdGC0YPQv9C90LAuJywgNDA5KTsKfQpmdW5jdGlvbiBsbHJfcmVhZF92YXJpYXRpb24oKSB7CiAgICAkcmF3ID0gbGxyX3Bvc3QoJ3ZhcmlhdGlvbl9pZCcpOwogICAgcmV0dXJuIHByZWdfbWF0Y2goJy9eWzEtOV1bMC05XXswLDE1fSQvRCcsICRyYXcpID8gbGxyX3ZhcmlhdGlvbigoaW50KSAkcmF3KSA6IG51bGw7Cn0KZnVuY3Rpb24gbGxyX2FqYXhfcXVvdGUoKSB7CiAgICBsbHJfYXV0aCgpOyAkdiA9IGxscl9yZWFkX3ZhcmlhdGlvbigpOyAkY2FydCA9IGxscl9jYXJ0KCk7CiAgICBpZiAoISR2IHx8ICEkY2FydCkgbGxyX2ZhaWwoJ9Ci0L7QstCw0YAg0L3QtSDQvdCw0LnQtNC10L0g0LjQu9C4INC60L7RgNC30LjQvdCwINC90LXQtNC+0YHRgtGD0L/QvdCwLicsIDQwNCk7CiAgICB3cF9zZW5kX2pzb25fc3VjY2VzcyhbJ3F1b3RlJyA9PiBsbHJfcXVvdGUoJHYsICRjYXJ0KV0pOwp9CmZ1bmN0aW9uIGxscl9hZGQoJHYsICRxdWFudGl0eSwgJGNhcnQpIHsKICAgIGlmICghJHYgfHwgISRjYXJ0IHx8ICRxdWFudGl0eSA9PT0gbnVsbCkgbGxyX2ZhaWwoJ9CS0YvQsdC10YDQuNGC0LUg0LTQvtC/0YPRgdGC0LjQvNGL0LUg0YDQsNC30LzQtdGAINC4INC60L7Qu9C40YfQtdGB0YLQstC+LicpOwogICAgJHF1b3RlID0gbGxyX3F1b3RlKCR2LCAkY2FydCk7CiAgICBpZiAoISRxdW90ZVsncHVyY2hhc2FibGUnXSB8fCAkcXVhbnRpdHkgPiAkcXVvdGVbJ2F2YWlsYWJsZSddKSBsbHJfZmFpbCgn0J3QtdC00L7RgdGC0LDRgtC+0YfQvdC+INGC0L7QstCw0YDQsCDQvdCwINGB0LrQu9Cw0LTQtS4nLCA0MDksICRxdW90ZSk7CiAgICAkcGFyZW50ID0gKGludCkgJHYtPmdldF9wYXJlbnRfaWQoKTsgJGF0dHJzID0gJHYtPmdldF92YXJpYXRpb25fYXR0cmlidXRlcygpOwogICAgaWYgKCFhcHBseV9maWx0ZXJzKCd3b29jb21tZXJjZV9hZGRfdG9fY2FydF92YWxpZGF0aW9uJywgdHJ1ZSwgJHBhcmVudCwgJHF1YW50aXR5LCAkdi0+Z2V0X2lkKCksICRhdHRycykpIGxscl9mYWlsKCdXb29Db21tZXJjZSDQvtGC0LrQu9C+0L3QuNC7INC00L7QsdCw0LLQu9C10L3QuNC1LicsIDQwOSwgJHF1b3RlKTsKICAgIHRyeSB7ICRrZXkgPSAkY2FydC0+YWRkX3RvX2NhcnQoJHBhcmVudCwgJHF1YW50aXR5LCAkdi0+Z2V0X2lkKCksICRhdHRycyk7IH0KICAgIGNhdGNoIChUaHJvd2FibGUgJGUpIHsgJGtleSA9IGZhbHNlOyB9CiAgICBpZiAoISRrZXkpIGxscl9mYWlsKCdXb29Db21tZXJjZSDQvdC1INC00L7QsdCw0LLQuNC7INGC0L7QstCw0YAuINCf0YDQvtCy0LXRgNGM0YLQtSDQutC+0YDQt9C40L3RgyDQuCDQvdCw0LvQuNGH0LjQtS4nLCA0MDksIGxscl9xdW90ZSgkdiwgJGNhcnQpKTsKICAgICRjYXJ0LT5jYWxjdWxhdGVfdG90YWxzKCk7CiAgICB3cF9zZW5kX2pzb25fc3VjY2VzcyhbJ2NhcnRfa2V5JyA9PiAka2V5LCAnY2FydF9jb3VudCcgPT4gJGNhcnQtPmdldF9jYXJ0X2NvbnRlbnRzX2NvdW50KCksICdjYXJ0X3RvdGFsJyA9PiAkY2FydC0+Z2V0X2NhcnRfdG90YWwoKSwgJ3F1b3RlJyA9PiBsbHJfcXVvdGUoJHYsICRjYXJ0KV0pOwp9CmZ1bmN0aW9uIGxscl9hamF4X2FkZCgpIHsgbGxyX2F1dGgoKTsgbGxyX2FkZChsbHJfcmVhZF92YXJpYXRpb24oKSwgbGxyX3F0eShsbHJfcG9zdCgncXVhbnRpdHknKSksIGxscl9jYXJ0KCkpOyB9CmZvcmVhY2ggKFsnbG9yYV9yZWFkeV9xdW90ZScgPT4gJ2xscl9hamF4X3F1b3RlJywgJ2xvcmFfcmVhZHlfYWRkJyA9PiAnbGxyX2FqYXhfYWRkJ10gYXMgJGFjdGlvbiA9PiAkaGFuZGxlcikgewogICAgYWRkX2FjdGlvbignd3BfYWpheF8nIC4gJGFjdGlvbiwgJGhhbmRsZXIpOyBhZGRfYWN0aW9uKCd3cF9hamF4X25vcHJpdl8nIC4gJGFjdGlvbiwgJGhhbmRsZXIpOwp9Ci8vIEd1YXJkIHRoZSBleGlzdGluZyB0aGVtZSBBSkFYIHBhdGhzIG9ubHkgZm9yIHBpbG90IHByb2R1Y3QvdmFyaWF0aW9uIElEcy4KZnVuY3Rpb24gbGxyX2xlZ2FjeV9hZGQoKSB7CiAgICAkcCA9IChpbnQpIGxscl9wb3N0KCdwcm9kdWN0X2lkJyk7ICRpZCA9IChpbnQpIGxscl9wb3N0KCd2YXJpYXRpb25faWQnKTsKICAgIGlmICghaW5fYXJyYXkoJHAsIGxscl9wYXJlbnRzKCksIHRydWUpICYmICFpbl9hcnJheSgkcCwgbGxyX2lkcygpLCB0cnVlKSAmJiAhaW5fYXJyYXkoJGlkLCBsbHJfaWRzKCksIHRydWUpKSByZXR1cm47CiAgICBsbHJfYXV0aCgnbG9yYWxleWFfbm9uY2UnKTsgJHYgPSBsbHJfcmVhZF92YXJpYXRpb24oKTsKICAgIGlmICghJHYgfHwgKGludCkgJHYtPmdldF9wYXJlbnRfaWQoKSAhPT0gJHApIGxscl9mYWlsKCfQndC10YHQvtCy0LzQtdGB0YLQuNC80YvQtSDRgtC+0LLQsNGAINC4INCy0LDRgNC40LDRhtC40Y8uJyk7CiAgICBsbHJfYWRkKCR2LCBsbHJfcXR5KGxscl9wb3N0KCdxdWFudGl0eScpKSwgbGxyX2NhcnQoKSk7Cn0KZnVuY3Rpb24gbGxyX2xlZ2FjeV91cGRhdGUoKSB7CiAgICAkY2FydCA9IGxscl9jYXJ0KCk7IGlmICghJGNhcnQpIHJldHVybjsKICAgICRrZXkgPSBsbHJfcG9zdCgnY2FydF9rZXknKTsgJGxpbmUgPSAkY2FydC0+Z2V0X2NhcnRfaXRlbSgka2V5KTsKICAgIGlmICghJGxpbmUgfHwgIWluX2FycmF5KChpbnQpICgkbGluZVsndmFyaWF0aW9uX2lkJ10gPz8gMCksIGxscl9pZHMoKSwgdHJ1ZSkpIHJldHVybjsKICAgIGlmICgoJF9TRVJWRVJbJ1JFUVVFU1RfTUVUSE9EJ10gPz8gJycpICE9PSAnUE9TVCcgfHwgIWNoZWNrX2FqYXhfcmVmZXJlcignbG9yYWxleWFfbm9uY2UnLCAnbm9uY2UnLCBmYWxzZSkpIGxscl9mYWlsKCfQntCx0L3QvtCy0LjRgtC1INGB0YLRgNCw0L3QuNGG0YMg0Lgg0L/QvtCy0YLQvtGA0LjRgtC1LicsIDQwMyk7CiAgICAkcXR5ID0gbGxyX3F0eShsbHJfcG9zdCgncXVhbnRpdHknKSwgdHJ1ZSk7ICR2ID0gbGxyX3ZhcmlhdGlvbigkbGluZVsndmFyaWF0aW9uX2lkJ10pOwogICAgaWYgKCRxdHkgPT09IG51bGwpIGxscl9mYWlsKCfQmtC+0LvQuNGH0LXRgdGC0LLQviDQtNC+0LvQttC90L4g0LHRi9GC0Ywg0YbQtdC70YvQvCDQvtGCIDAg0LTQviA5OTkuJyk7CiAgICBpZiAoJHF0eSA+IDAgJiYgKCEkdiB8fCAhJHYtPmlzX2luX3N0b2NrKCkgfHwgISR2LT5pc19wdXJjaGFzYWJsZSgpIHx8ICRxdHkgPiBsbHJfYXZhaWxhYmxlKCR2LCAkY2FydCwgJGtleSkpKSBsbHJfZmFpbCgn0J3QtdC00L7RgdGC0LDRgtC+0YfQvdC+INGC0L7QstCw0YDQsCDQvdCwINGB0LrQu9Cw0LTQtS4nLCA0MDkpOwogICAgLy8gTGV0IHRoZSBleGlzdGluZyBoYW5kbGVyIHBlcmZvcm0gdGhlIHN0YW5kYXJkIHVwZGF0ZS9yZW1vdmFsLgp9CmZvcmVhY2ggKFsnd3BfYWpheF8nLCAnd3BfYWpheF9ub3ByaXZfJ10gYXMgJHByZWZpeCkgewogICAgYWRkX2FjdGlvbigkcHJlZml4IC4gJ2xvcmFsZXlhX2FkZF90b19jYXJ0JywgJ2xscl9sZWdhY3lfYWRkJywgMSk7CiAgICBhZGRfYWN0aW9uKCRwcmVmaXggLiAnbG9yYWxleWFfdXBkYXRlX2NhcnRfaXRlbScsICdsbHJfbGVnYWN5X3VwZGF0ZScsIDEpOwp9CmFkZF9maWx0ZXIoJ3dvb2NvbW1lcmNlX3VwZGF0ZV9jYXJ0X3ZhbGlkYXRpb24nLCBmdW5jdGlvbiAoJHBhc3NlZCwgJGtleSwgJHZhbHVlcywgJHF1YW50aXR5KSB7CiAgICBpZiAoISRwYXNzZWQgfHwgIWluX2FycmF5KChpbnQpICgkdmFsdWVzWyd2YXJpYXRpb25faWQnXSA/PyAwKSwgbGxyX2lkcygpLCB0cnVlKSB8fCAoaW50KSAkcXVhbnRpdHkgPT09IDApIHJldHVybiAkcGFzc2VkOwogICAgJHYgPSBsbHJfdmFyaWF0aW9uKCR2YWx1ZXNbJ3ZhcmlhdGlvbl9pZCddKTsgJHF0eSA9IGxscl9xdHkoJHF1YW50aXR5KTsKICAgIGlmICgkcXR5ID09PSBudWxsIHx8ICEkdiB8fCAhJHYtPmlzX2luX3N0b2NrKCkgfHwgISR2LT5pc19wdXJjaGFzYWJsZSgpIHx8ICRxdHkgPiBsbHJfYXZhaWxhYmxlKCR2LCBsbHJfY2FydCgpLCAka2V5KSkgewogICAgICAgIHdjX2FkZF9ub3RpY2UoJ9Cd0LXQtNC+0YHRgtCw0YLQvtGH0L3QviDQs9C+0YLQvtCy0YvRhSDQuNC30LTQtdC70LjQuSDQvdCwINGB0LrQu9Cw0LTQtS4nLCAnZXJyb3InKTsgcmV0dXJuIGZhbHNlOwogICAgfQogICAgcmV0dXJuIHRydWU7Cn0sIDEwLCA0KTsKYWRkX2ZpbHRlcignd29vY29tbWVyY2VfYXR0cmlidXRlX2xhYmVsJywgZnVuY3Rpb24gKCRsYWJlbCwgJG5hbWUpIHsKICAgIHJldHVybiBbJ2xscmVhZHlfc2l6ZScgPT4gJ9Cg0LDQt9C80LXRgCcsICdsbHJlYWR5X3NoYWRlJyA9PiAn0J7RgtGC0LXQvdC+0LonXVskbmFtZV0gPz8gJGxhYmVsOwp9LCAxMCwgMik7Ci8vIE5hdGl2ZSBXb29Db21tZXJjZSBvd25zIGxpbmUtaXRlbSBtZXRhZGF0YSwgY2hlY2tvdXQgcmVzZXJ2YXRpb25zIGFuZCBzdG9jayB0cmFuc2l0aW9ucy4KYWRkX2FjdGlvbignd3BfZm9vdGVyJywgZnVuY3Rpb24gKCkgewogICAgJHN0YXRlID0gbGxyX3N0YXRlKCk7CiAgICBpZiAoIWxscl9ydW5uaW5nKCkgfHwgIWlzX3BhZ2UoKGludCkgKCRzdGF0ZVsncGFnZV9pZCddID8/IDApKSB8fCAhZnVuY3Rpb25fZXhpc3RzKCd3Y19nZXRfY2FydF91cmwnKSkgcmV0dXJuOwogICAgJHJvd3MgPSBbXTsKICAgIGZvcmVhY2ggKGxscl9pZHMoKSBhcyAkaWQpIHsKICAgICAgICAkdiA9IGxscl92YXJpYXRpb24oJGlkKTsgaWYgKCEkdiB8fCAkdi0+Z2V0X3N0YXR1cygpICE9PSAncHVibGlzaCcpIGNvbnRpbnVlOwogICAgICAgICRwID0gd2NfZ2V0X3Byb2R1Y3QoJHYtPmdldF9wYXJlbnRfaWQoKSk7IGlmICghJHAgfHwgJHAtPmdldF9zdGF0dXMoKSAhPT0gJ3B1Ymxpc2gnKSBjb250aW51ZTsKICAgICAgICAkYSA9ICR2LT5nZXRfYXR0cmlidXRlcygpOwogICAgICAgICRtYXRlcmlhbCA9IChzdHJpbmcpICRwLT5nZXRfbWV0YSgnX2xvcmFfcmVhZHlfbWF0ZXJpYWwnKTsgJGdyb3VwID0gKHN0cmluZykgJHAtPmdldF9tZXRhKCdfbG9yYV9yZWFkeV9ncm91cCcpOwogICAgICAgIGlmIChlbXB0eSgkYVsnbGxyZWFkeV9zaXplJ10pIHx8IGVtcHR5KCRhWydsbHJlYWR5X3NoYWRlJ10pIHx8ICEkbWF0ZXJpYWwgfHwgISRncm91cCkgY29udGludWU7CiAgICAgICAgJHJvd3NbXSA9IFsnaWQnID0+ICRpZCwgJ21hdGVyaWFsJyA9PiAkbWF0ZXJpYWwsICdncm91cCcgPT4gJGdyb3VwLCAnc2hhZGUnID0+ICRhWydsbHJlYWR5X3NoYWRlJ10sICdzaXplJyA9PiAkYVsnbGxyZWFkeV9zaXplJ11dOwogICAgfQogICAgJGFqYXggPSBhZG1pbl91cmwoJ2FkbWluLWFqYXgucGhwJyk7ICRjYXJ0ID0gd2NfZ2V0X2NhcnRfdXJsKCk7CiAgICBpZiAoJGFqYXggIT09ICdodHRwczovL2xvcmFsZXlhLnJ1L3Rlc3Qvd3AtYWRtaW4vYWRtaW4tYWpheC5waHAnIHx8IHN0cnBvcygkY2FydCwgJ2h0dHBzOi8vbG9yYWxleWEucnUvdGVzdC8nKSAhPT0gMCkgcmV0dXJuOwogICAgJGNvbmZpZyA9IFsnYWpheCcgPT4gJGFqYXgsICdjYXJ0JyA9PiAkY2FydCwgJ25vbmNlJyA9PiB3cF9jcmVhdGVfbm9uY2UoJ2xvcmFfcmVhZHlfMDEnKSwgJ3Jvd3MnID0+ICRyb3dzXTsKICAgIGVjaG8gJzxzdHlsZT4jbG9yYS1yZWFkeS1maWVsZHttYXJnaW46MCAwIDFyZW07cGFkZGluZzowO2JvcmRlcjowfSNsb3JhLXJlYWR5LWZpZWxkIGxhYmVse2Rpc3BsYXk6YmxvY2s7Y29sb3I6I2U4ZTBkMDttYXJnaW4tYm90dG9tOi4zNXJlbX0jbG9yYS1yZWFkeS1zaXple2Rpc3BsYXk6YmxvY2s7d2lkdGg6MTAwJTtwYWRkaW5nOi41NXJlbTtiYWNrZ3JvdW5kOiMxYTE5MTc7Y29sb3I6I2U4ZTBkMDtib3JkZXI6MXB4IHNvbGlkICNjNWE1NWF9I2xvcmEtcmVhZHktZmllbGRbaGlkZGVuXSwjbG9yYS1yZWFkeS1jYXJ0W2hpZGRlbl17ZGlzcGxheTpub25lIWltcG9ydGFudH08L3N0eWxlPic7CiAgICBlY2hvICc8c2NyaXB0IHR5cGU9ImFwcGxpY2F0aW9uL2pzb24iIGlkPSJsb3JhLXJlYWR5LWNvbmZpZyI+JyAuIHdwX2pzb25fZW5jb2RlKCRjb25maWcsIEpTT05fSEVYX1RBRyB8IEpTT05fSEVYX0FNUCB8IEpTT05fSEVYX0FQT1MgfCBKU09OX0hFWF9RVU9UIHwgSlNPTl9VTkVTQ0FQRURfVU5JQ09ERSkgLiAnPC9zY3JpcHQ+JzsKICAgIGVjaG8gJzxzY3JpcHQ+JzsKICAgIGVjaG8gPDw8J0xPUkFfUkVBRFlfSlMnCihmdW5jdGlvbiAoKSB7CiAgICAndXNlIHN0cmljdCc7CiAgICBjb25zdCBjZmdFbCA9IGRvY3VtZW50LmdldEVsZW1lbnRCeUlkKCdsb3JhLXJlYWR5LWNvbmZpZycpOwogICAgY29uc3QgZGlhbG9nID0gZG9jdW1lbnQuZ2V0RWxlbWVudEJ5SWQoJ2xsMDUtZGlhbG9nJyk7CiAgICBjb25zdCBvcmRlciA9IGRvY3VtZW50LmdldEVsZW1lbnRCeUlkKCdsbDA1LW1vZGFsLW9yZGVyJyk7CiAgICBjb25zdCBxdHkgPSBkb2N1bWVudC5nZXRFbGVtZW50QnlJZCgnbGwwNS1xdHknKTsKICAgIGNvbnN0IGJ1eSA9IGRpYWxvZyAmJiBkaWFsb2cucXVlcnlTZWxlY3RvcignLmxsMDUtYnV5Jyk7CiAgICBjb25zdCBub3RlID0gZG9jdW1lbnQuZ2V0RWxlbWVudEJ5SWQoJ2xsMDUtYnV5LW5vdGUnKTsKICAgIGlmICghY2ZnRWwgfHwgIWRpYWxvZyB8fCAhb3JkZXIgfHwgIXF0eSB8fCAhYnV5IHx8ICFub3RlKSByZXR1cm47CiAgICBjb25zdCBjZmcgPSBKU09OLnBhcnNlKGNmZ0VsLnRleHRDb250ZW50KTsKICAgIGNvbnN0IGZpZWxkID0gZG9jdW1lbnQuY3JlYXRlRWxlbWVudCgnZmllbGRzZXQnKTsKICAgIGZpZWxkLmlkID0gJ2xvcmEtcmVhZHktZmllbGQnOyBmaWVsZC5oaWRkZW4gPSB0cnVlOwogICAgY29uc3QgbGFiZWwgPSBkb2N1bWVudC5jcmVhdGVFbGVtZW50KCdsYWJlbCcpOwogICAgbGFiZWwuaHRtbEZvciA9ICdsb3JhLXJlYWR5LXNpemUnOyBsYWJlbC50ZXh0Q29udGVudCA9ICfQoNCw0LfQvNC10YAg0LPQvtGC0L7QstC+0LPQviDQuNC30LTQtdC70LjRjyc7CiAgICBjb25zdCBzaXplID0gZG9jdW1lbnQuY3JlYXRlRWxlbWVudCgnc2VsZWN0Jyk7CiAgICBzaXplLmlkID0gJ2xvcmEtcmVhZHktc2l6ZSc7IHNpemUuc2V0QXR0cmlidXRlKCdhcmlhLWRlc2NyaWJlZGJ5JywgJ2xsMDUtYnV5LW5vdGUnKTsKICAgIGZpZWxkLmFwcGVuZChsYWJlbCwgc2l6ZSk7CiAgICBxdHkuY2xvc2VzdCgnLmxsMDUtcXR5JykuYmVmb3JlKGZpZWxkKTsKICAgIGNvbnN0IGNhcnQgPSBkb2N1bWVudC5jcmVhdGVFbGVtZW50KCdhJyk7CiAgICBjYXJ0LmlkID0gJ2xvcmEtcmVhZHktY2FydCc7IGNhcnQuY2xhc3NOYW1lID0gJ2xsMDUtYnRuJzsKICAgIGNhcnQuaHJlZiA9IGNmZy5jYXJ0OyBjYXJ0LnRleHRDb250ZW50ID0gJ9Cf0LXRgNC10LnRgtC4INCyINC60L7RgNC30LjQvdGDJzsgY2FydC5oaWRkZW4gPSB0cnVlOwogICAgbm90ZS5hZnRlcihjYXJ0KTsgbm90ZS5zZXRBdHRyaWJ1dGUoJ2FyaWEtbGl2ZScsICdwb2xpdGUnKTsKICAgIGxldCBzZWxlY3Rpb24gPSAnJywgcXVvdGUgPSBudWxsLCBzZXJpYWwgPSAwLCBhZGRpbmcgPSBmYWxzZSwgbG9hZGluZyA9IGZhbHNlLCBwcmVmaXggPSAnJzsKICAgIGNvbnN0IGRlZmF1bHROb3RlID0gbm90ZS50ZXh0Q29udGVudDsKICAgIGZ1bmN0aW9uIHZhbGlkUXVhbnRpdHkoKSB7IHJldHVybiAvXlsxLTldWzAtOV17MCwyfSQvLnRlc3QocXR5LnZhbHVlKSA/IE51bWJlcihxdHkudmFsdWUpIDogMDsgfQogICAgZnVuY3Rpb24gcGFpbnQobWVzc2FnZSkgewogICAgICAgIGJ1eS5kaXNhYmxlZCA9IGFkZGluZyB8fCBsb2FkaW5nIHx8ICFxdW90ZSB8fCAhcXVvdGUucHVyY2hhc2FibGUgfHwgIXZhbGlkUXVhbnRpdHkoKSB8fCB2YWxpZFF1YW50aXR5KCkgPiBxdW90ZS5hdmFpbGFibGU7CiAgICAgICAgaWYgKHR5cGVvZiBtZXNzYWdlID09PSAnc3RyaW5nJykgeyBub3RlLnRleHRDb250ZW50ID0gbWVzc2FnZTsgcmV0dXJuOyB9CiAgICAgICAgaWYgKCFxdW90ZSkgcmV0dXJuOwogICAgICAgIGNvbnN0IGRldGFpbHMgPSBxdW90ZS5wcmljZSArICcg0LfQsCDRiNGCLiDCtyDQntGB0YLQsNGC0L7QujogJyArIHF1b3RlLnN0b2NrICsgJyDRiNGCLiDCtyDQlNC+0YHRgtGD0L/QvdC+INC00LvRjyDQtNC+0LHQsNCy0LvQtdC90LjRjzogJyArIHF1b3RlLmF2YWlsYWJsZSArICcg0YjRgi4nOwogICAgICAgIGNvbnN0IHdhcm5pbmcgPSAhcXVvdGUucHVyY2hhc2FibGUgfHwgIXF1b3RlLmF2YWlsYWJsZSA/ICcg0KHQtdC50YfQsNGBINC90LXQtNC+0YHRgtGD0L/QvdC+LicgOgogICAgICAgICAgICAhdmFsaWRRdWFudGl0eSgpID8gJyDQo9C60LDQttC40YLQtSDRhtC10LvQvtC1INC60L7Qu9C40YfQtdGB0YLQstC+INC+0YIgMSDQtNC+IDk5OS4nIDoKICAgICAgICAgICAgdmFsaWRRdWFudGl0eSgpID4gcXVvdGUuYXZhaWxhYmxlID8gJyDQndC10LTQvtGB0YLQsNGC0L7Rh9C90L4g0L7RgdGC0LDRgtC60LAuJyA6ICcnOwogICAgICAgIG5vdGUudGV4dENvbnRlbnQgPSAocHJlZml4ID8gcHJlZml4ICsgJyAnIDogJycpICsgZGV0YWlscyArIHdhcm5pbmc7CiAgICB9CiAgICBmdW5jdGlvbiBzZXRPcHRpb25zKHJvd3MpIHsKICAgICAgICBzaXplLnJlcGxhY2VDaGlsZHJlbihuZXcgT3B0aW9uKCfQktGL0LHQtdGA0LjRgtC1INGA0LDQt9C80LXRgCcsICcnKSk7CiAgICAgICAgcm93cy5mb3JFYWNoKHJvdyA9PiBzaXplLmFkZChuZXcgT3B0aW9uKHJvdy5zaXplLCBTdHJpbmcocm93LmlkKSkpKTsKICAgIH0KICAgIGFzeW5jIGZ1bmN0aW9uIHJlcXVlc3QoYWN0aW9uLCBmaWVsZHMpIHsKICAgICAgICBjb25zdCBlbmRwb2ludCA9IG5ldyBVUkwoY2ZnLmFqYXgsIGxvY2F0aW9uLmhyZWYpOwogICAgICAgIGlmIChsb2NhdGlvbi5vcmlnaW4gIT09ICdodHRwczovL2xvcmFsZXlhLnJ1JyB8fCAhbG9jYXRpb24ucGF0aG5hbWUuc3RhcnRzV2l0aCgnL3Rlc3QvJykgfHwKICAgICAgICAgICAgZW5kcG9pbnQub3JpZ2luICE9PSBsb2NhdGlvbi5vcmlnaW4gfHwgZW5kcG9pbnQucGF0aG5hbWUgIT09ICcvdGVzdC93cC1hZG1pbi9hZG1pbi1hamF4LnBocCcpIHRocm93IEVycm9yKCd1bnNhZmUgZW5kcG9pbnQnKTsKICAgICAgICBjb25zdCBib2R5ID0gbmV3IFVSTFNlYXJjaFBhcmFtcyhPYmplY3QuYXNzaWduKHthY3Rpb24sIG5vbmNlOiBjZmcubm9uY2V9LCBmaWVsZHMpKTsKICAgICAgICBjb25zdCByZXNwb25zZSA9IGF3YWl0IGZldGNoKGVuZHBvaW50LmhyZWYsIHttZXRob2Q6ICdQT1NUJywgY3JlZGVudGlhbHM6ICdzYW1lLW9yaWdpbicsIHJlZGlyZWN0OiAnZXJyb3InLCBib2R5LCBjYWNoZTogJ25vLXN0b3JlJ30pOwogICAgICAgIGNvbnN0IHJlc3VsdCA9IGF3YWl0IHJlc3BvbnNlLmpzb24oKTsKICAgICAgICBpZiAoIXJlc3VsdCB8fCB0eXBlb2YgcmVzdWx0LnN1Y2Nlc3MgIT09ICdib29sZWFuJykgdGhyb3cgRXJyb3IoJ2ludmFsaWQgcmVzcG9uc2UnKTsKICAgICAgICBpZiAoIXJlc3BvbnNlLm9rICYmIHJlc3VsdC5zdWNjZXNzKSB0aHJvdyBFcnJvcignaW52YWxpZCBzdGF0dXMnKTsKICAgICAgICByZXR1cm4gcmVzdWx0OwogICAgfQogICAgZnVuY3Rpb24gc3luYygpIHsKICAgICAgICBjb25zdCBwYXJhbXMgPSBuZXcgVVJMKG9yZGVyLmhyZWYpLnNlYXJjaFBhcmFtczsKICAgICAgICBjb25zdCBtYXRlcmlhbCA9IHBhcmFtcy5nZXQoJ2xvcmFfbWF0ZXJpYWwnKSB8fCAnJzsKICAgICAgICBjb25zdCBncm91cCA9IHBhcmFtcy5nZXQoJ2xvcmFfdmFyaWFudCcpIHx8ICcnOwogICAgICAgIGNvbnN0IHNoYWRlID0gcGFyYW1zLmdldCgnbG9yYV9zaGFkZScpIHx8ICcnOwogICAgICAgIGNvbnN0IHJlbGV2YW50ID0gZGlhbG9nLm9wZW4gJiYgIW9yZGVyLmhpZGRlbiAmJiAhIW1hdGVyaWFsOwogICAgICAgIGNvbnN0IGtleSA9IHJlbGV2YW50ID8gSlNPTi5zdHJpbmdpZnkoW21hdGVyaWFsLCBncm91cCwgc2hhZGVdKSA6ICcnOwogICAgICAgIGlmIChzZWxlY3Rpb24gPT09IGtleSkgcmV0dXJuOwogICAgICAgIHNlbGVjdGlvbiA9IGtleTsgKytzZXJpYWw7IHF1b3RlID0gbnVsbDsgbG9hZGluZyA9IGZhbHNlOyBwcmVmaXggPSAnJzsgY2FydC5oaWRkZW4gPSB0cnVlOwogICAgICAgIGNvbnN0IHJvd3MgPSByZWxldmFudCAmJiBzaGFkZSA/IGNmZy5yb3dzLmZpbHRlcihyID0+IHIubWF0ZXJpYWwgPT09IG1hdGVyaWFsICYmIHIuZ3JvdXAgPT09IGdyb3VwICYmIHIuc2hhZGUgPT09IHNoYWRlKSA6IFtdOwogICAgICAgIGZpZWxkLmhpZGRlbiA9ICFyb3dzLmxlbmd0aDsKICAgICAgICBzZXRPcHRpb25zKHJvd3MpOwogICAgICAgIHBhaW50KCFyZWxldmFudCA/IGRlZmF1bHROb3RlIDogIXNoYWRlID8gJ9CU0LvRjyDQv9C+0LrRg9C/0LrQuCDQs9C+0YLQvtCy0L7Qs9C+INC40LfQtNC10LvQuNGPINCy0YvQsdC10YDQuNGC0LUg0L7RgtGC0LXQvdC+0LouJyA6CiAgICAgICAgICAgIHJvd3MubGVuZ3RoID8gJ9Ci0LXRgdGC0L7QstGL0Lkg0LDRgdGB0L7RgNGC0LjQvNC10L3Rgi4g0JLRi9Cx0LXRgNC40YLQtSDRgNCw0LfQvNC10YAsINGH0YLQvtCx0Ysg0YPQt9C90LDRgtGMINGG0LXQvdGDINC4INC90LDQu9C40YfQuNC1LicgOgogICAgICAgICAgICAn0JPQvtGC0L7QstGL0YUg0LjQt9C00LXQu9C40Lkg0Y3RgtC+0LPQviDQvtGC0YLQtdC90LrQsCDQv9C+0LrQsCDQvdC10YIuINCU0L7RgdGC0YPQv9C10L0g0LjQvdC00LjQstC40LTRg9Cw0LvRjNC90YvQuSDQv9C+0YjQuNCyLicpOwogICAgfQogICAgYXN5bmMgZnVuY3Rpb24gcmVmcmVzaCgpIHsKICAgICAgICBjb25zdCB0aWNrZXQgPSArK3NlcmlhbDsgcXVvdGUgPSBudWxsOyBwcmVmaXggPSAnJzsgY2FydC5oaWRkZW4gPSB0cnVlOwogICAgICAgIGlmICghc2l6ZS52YWx1ZSB8fCBmaWVsZC5oaWRkZW4pIHsgbG9hZGluZyA9IGZhbHNlOyBwYWludCgn0JLRi9Cx0LXRgNC40YLQtSDRgNCw0LfQvNC10YAuJyk7IHJldHVybjsgfQogICAgICAgIGxvYWRpbmcgPSB0cnVlOyBwYWludCgn0J/RgNC+0LLQtdGA0Y/QtdC8INGG0LXQvdGDINC4INGB0LrQu9Cw0LTRgdC60L7QuSDQvtGB0YLQsNGC0L7QuuKApicpOwogICAgICAgIHRyeSB7CiAgICAgICAgICAgIGNvbnN0IHIgPSBhd2FpdCByZXF1ZXN0KCdsb3JhX3JlYWR5X3F1b3RlJywge3ZhcmlhdGlvbl9pZDogc2l6ZS52YWx1ZX0pOwogICAgICAgICAgICBpZiAodGlja2V0ICE9PSBzZXJpYWwpIHJldHVybjsKICAgICAgICAgICAgaWYgKHIuc3VjY2VzcykgcXVvdGUgPSByLmRhdGEucXVvdGU7CiAgICAgICAgICAgIGVsc2UgeyBsb2FkaW5nID0gZmFsc2U7IHBhaW50KHIuZGF0YSAmJiByLmRhdGEubWVzc2FnZSB8fCAn0J3QtSDRg9C00LDQu9C+0YHRjCDQv9C+0LvRg9GH0LjRgtGMINC90LDQu9C40YfQuNC1LicpOyByZXR1cm47IH0KICAgICAgICAgICAgbG9hZGluZyA9IGZhbHNlOyBwYWludCgpOwogICAgICAgIH0gY2F0Y2ggKF8pIHsKICAgICAgICAgICAgaWYgKHRpY2tldCAhPT0gc2VyaWFsKSByZXR1cm47CiAgICAgICAgICAgIGxvYWRpbmcgPSBmYWxzZTsgcGFpbnQoJ9Cd0LUg0YPQtNCw0LvQvtGB0Ywg0L/QvtC70YPRh9C40YLRjCDRhtC10L3RgyDQuCDQvdCw0LvQuNGH0LjQtS4g0JLRi9Cx0LXRgNC40YLQtSDRgNCw0LfQvNC10YAg0L/QvtCy0YLQvtGA0L3Qvi4nKTsKICAgICAgICB9CiAgICB9CiAgICBzaXplLmFkZEV2ZW50TGlzdGVuZXIoJ2NoYW5nZScsIHJlZnJlc2gpOwogICAgcXR5LmFkZEV2ZW50TGlzdGVuZXIoJ2lucHV0JywgKCkgPT4geyBpZiAocXVvdGUpIHBhaW50KCk7IH0pOwogICAgYnV5LmFkZEV2ZW50TGlzdGVuZXIoJ2NsaWNrJywgYXN5bmMgKCkgPT4gewogICAgICAgIGlmIChidXkuZGlzYWJsZWQgfHwgYWRkaW5nIHx8ICFxdW90ZSB8fCAhdmFsaWRRdWFudGl0eSgpKSByZXR1cm47CiAgICAgICAgY29uc3QgdGlja2V0ID0gc2VyaWFsLCBpZCA9IHNpemUudmFsdWUsIGFtb3VudCA9IHZhbGlkUXVhbnRpdHkoKTsKICAgICAgICBhZGRpbmcgPSB0cnVlOyBzaXplLmRpc2FibGVkID0gdHJ1ZTsgcXR5LmRpc2FibGVkID0gdHJ1ZTsgcGFpbnQoJ9CU0L7QsdCw0LLQu9GP0LXQvCDQsiDQutC+0YDQt9C40L3Rg+KApicpOwogICAgICAgIHRyeSB7CiAgICAgICAgICAgIGNvbnN0IHIgPSBhd2FpdCByZXF1ZXN0KCdsb3JhX3JlYWR5X2FkZCcsIHt2YXJpYXRpb25faWQ6IGlkLCBxdWFudGl0eTogU3RyaW5nKGFtb3VudCl9KTsKICAgICAgICAgICAgaWYgKHIuc3VjY2VzcykgewogICAgICAgICAgICAgICAgZG9jdW1lbnQucXVlcnlTZWxlY3RvckFsbCgnLmNhcnQtY291bnQnKS5mb3JFYWNoKGVsID0+IHsgZWwudGV4dENvbnRlbnQgPSBTdHJpbmcoci5kYXRhLmNhcnRfY291bnQpOyB9KTsKICAgICAgICAgICAgICAgIGRvY3VtZW50LmJvZHkuZGlzcGF0Y2hFdmVudChuZXcgQ3VzdG9tRXZlbnQoJ2xvcmEtcmVhZHktY2FydC11cGRhdGVkJywge2RldGFpbDoge2NhcnRfY291bnQ6IHIuZGF0YS5jYXJ0X2NvdW50fX0pKTsKICAgICAgICAgICAgICAgIGlmICh0aWNrZXQgPT09IHNlcmlhbCkgeyBxdW90ZSA9IHIuZGF0YS5xdW90ZTsgcHJlZml4ID0gJ9CU0L7QsdCw0LLQu9C10L3QvjogJyArIGFtb3VudCArICcg0YjRgi4nOyBjYXJ0LmhpZGRlbiA9IGZhbHNlOyB9CiAgICAgICAgICAgIH0gZWxzZSBpZiAodGlja2V0ID09PSBzZXJpYWwpIHsKICAgICAgICAgICAgICAgIHF1b3RlID0gci5kYXRhICYmIHIuZGF0YS5xdW90ZSB8fCBudWxsOwogICAgICAgICAgICAgICAgcHJlZml4ID0gci5kYXRhICYmIHIuZGF0YS5tZXNzYWdlIHx8ICfQndC1INGD0LTQsNC70L7RgdGMINC00L7QsdCw0LLQuNGC0Ywg0YLQvtCy0LDRgC4nOwogICAgICAgICAgICB9CiAgICAgICAgfSBjYXRjaCAoXykgewogICAgICAgICAgICBpZiAodGlja2V0ID09PSBzZXJpYWwpIHsgcXVvdGUgPSBudWxsOyBwcmVmaXggPSAn0J3QtSDRg9C00LDQu9C+0YHRjCDQv9C+0LTRgtCy0LXRgNC00LjRgtGMINC00L7QsdCw0LLQu9C10L3QuNC1LiDQn9GA0L7QstC10YDRjNGC0LUg0LrQvtGA0LfQuNC90YMg0L/QtdGA0LXQtCDQv9C+0LLRgtC+0YDQvtC8Lic7IGNhcnQuaGlkZGVuID0gZmFsc2U7IH0KICAgICAgICB9IGZpbmFsbHkgewogICAgICAgICAgICBhZGRpbmcgPSBmYWxzZTsgc2l6ZS5kaXNhYmxlZCA9IGZhbHNlOyBxdHkuZGlzYWJsZWQgPSBmYWxzZTsKICAgICAgICAgICAgaWYgKHRpY2tldCA9PT0gc2VyaWFsKSB7IGlmIChxdW90ZSkgcGFpbnQoKTsgZWxzZSBwYWludChwcmVmaXggfHwgJ9CS0YvQsdC10YDQuNGC0LUg0YDQsNC30LzQtdGAINC/0L7QstGC0L7RgNC90L4uJyk7IH0KICAgICAgICAgICAgZWxzZSBpZiAocXVvdGUpIHBhaW50KCk7IGVsc2UgYnV5LmRpc2FibGVkID0gdHJ1ZTsKICAgICAgICB9CiAgICB9KTsKICAgIGNvbnN0IG9ic2VydmVyID0gbmV3IE11dGF0aW9uT2JzZXJ2ZXIoc3luYyk7CiAgICBvYnNlcnZlci5vYnNlcnZlKG9yZGVyLCB7YXR0cmlidXRlczogdHJ1ZSwgYXR0cmlidXRlRmlsdGVyOiBbJ2hyZWYnLCAnaGlkZGVuJ119KTsKICAgIG9ic2VydmVyLm9ic2VydmUoZGlhbG9nLCB7YXR0cmlidXRlczogdHJ1ZSwgYXR0cmlidXRlRmlsdGVyOiBbJ29wZW4nXX0pOwogICAgc3luYygpOwp9KSgpOwpMT1JBX1JFQURZX0pTOwogICAgZWNobyAnPC9zY3JpcHQ+JzsKfSwgOTkpOwo=';
if (basename(__DIR__) !== 'test' || ($_SERVER['HTTP_HOST'] ?? '') !== 'loraleya.ru' ||
    parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) !== '/test/lora-commerce-01.php') {
    http_response_code(403); exit('Test-only installer.');
}
require_once __DIR__ . '/wp-load.php';
if (realpath(ABSPATH) !== realpath(__DIR__) || rtrim(home_url('/'), '/') !== LRC_BASE || rtrim(site_url('/'), '/') !== LRC_BASE) {
    http_response_code(403); exit('Test WordPress not confirmed.');
}
if (!is_user_logged_in() || !current_user_can('manage_options') || !current_user_can('manage_woocommerce')) {
    http_response_code(403); exit('Log in to the test WordPress as administrator.');
}
nocache_headers(); header('X-Robots-Tag: noindex, nofollow', true);
function lrc_require($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function lrc_escape($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function lrc_payload() {
    $s = base64_decode(LRC_MODULE_B64, true);
    lrc_require(is_string($s) && hash('sha256', $s) === LRC_MODULE_SHA, 'Нарушена контрольная сумма модуля.');
    return $s;
}
function lrc_sources() {
    return [
        'page-individualnyy-zakaz.php' => '4f534adcde27d55bb76f544ba597879a50310b0574bf313086032f9a501aab84',
        'assets/js/custom-order.js' => 'ed9ca5373b42e782972a884c5ffac0f875023c2a74c131a4ebe6a2364367a263',
        'inc/custom-order-workflow.php' => 'd5d4632fbed55b403e2b13f32358a4b6105bc88473942858b2bab90d08a3e47e',
        'functions.php' => '3ca04447b9d9545d9517c8361299fef8a5bd774f84fc70625a9451deded3f69b',
        'page-curtains.php' => '60cdd9f3bd1a1862eccdaf8d5da16632fa92387d0e9c0e41f2ad08c9fe9381f2',
    ];
}
function lrc_check_sources() {
    $theme = realpath(get_stylesheet_directory());
    lrc_require($theme === realpath(__DIR__) . '/wp-content/themes/loraleya' && realpath(get_template_directory()) === $theme, 'Не подтверждена активная тестовая тема loraleya.');
    foreach (lrc_sources() as $path => $sha) {
        $file = $theme . '/' . $path;
        lrc_require(is_file($file) && is_readable($file) && realpath($file) === $file && hash_equals($sha, hash_file('sha256', $file)), 'Исходник отличается от принятой версии: ' . $path . '. Остановка без изменения темы.');
    }
}
function lrc_mu_dir() {
    $content = realpath(WP_CONTENT_DIR);
    lrc_require($content === realpath(__DIR__) . '/wp-content' && WPMU_PLUGIN_DIR === $content . '/mu-plugins', 'Не подтверждён локальный каталог mu-plugins.');
    $mu = WPMU_PLUGIN_DIR;
    lrc_require(!is_link($mu) && (!file_exists($mu) || (is_dir($mu) && realpath($mu) === $mu)), 'Недопустимый каталог mu-plugins.');
    return $mu;
}
function lrc_spec() {
    $page = get_page_by_path('curtains', OBJECT, 'page');
    lrc_require($page && $page->post_status === 'publish' && rtrim(get_permalink($page), '/') === LRC_BASE . '/curtains', 'Не найдена тестовая страница штор.');
    $raw = get_post_meta($page->ID, 'lora_curtains_catalog_v2', true);
    $catalog = is_string($raw) ? json_decode($raw, true) : $raw;
    lrc_require(is_array($catalog), 'Каталог штор не прочитан.');
    // Values below are deliberately synthetic; not customer-approved prices or real warehouse quantities.
    $products = [
        ['material' => 'velvet', 'group' => 'plain', 'name' => 'ТЕСТ — Готовые шторы, бархат однотонный', 'sku' => 'LORA-QA-READY-VELVET', 'sizes' => ['140 × 260 см', '150 × 270 см'], 'prices' => ['5900', '6500', '6100', '6700'], 'stocks' => [5, 0, 3, 7]],
        ['material' => 'tulle', 'group' => 'mesh', 'name' => 'ТЕСТ — Готовый тюль, сетка', 'sku' => 'LORA-QA-READY-TULLE', 'sizes' => ['150 × 260 см', '200 × 270 см'], 'prices' => ['2400', '2900', '2500', '3000'], 'stocks' => [6, 0, 4, 8]],
    ];
    foreach ($products as &$p) {
        $rows = $catalog['items'][$p['material']][$p['group']] ?? null;
        lrc_require(is_array($rows) && count($rows) >= 2, 'Недостаточно оттенков: ' . $p['material']);
        $p['shades'] = [];
        foreach (array_slice(array_values($rows), 0, 2) as $row) {
            lrc_require(is_array($row) && is_string($row['name'] ?? null), 'Некорректный оттенок каталога.');
            $name = sanitize_text_field($row['name']); $photo = absint($row['photo_id'] ?? 0);
            lrc_require($name !== '' && strpos($name, '|') === false && !in_array($name, array_column($p['shades'], 'name'), true) && $photo && wp_attachment_is_image($photo), 'Некорректный или дублирующийся оттенок/фото: ' . $p['material']);
            $p['shades'][] = ['name' => $name, 'photo' => $photo];
        }
        $p['variations'] = [];
        foreach ($p['shades'] as $i => $shade) foreach ($p['sizes'] as $j => $size) {
            $k = $i * 2 + $j;
            $p['variations'][] = ['sku' => $p['sku'] . '-' . sprintf('%02d-%02d', $i + 1, $j + 1), 'shade' => $shade['name'], 'size' => $size, 'photo' => $shade['photo'], 'price' => $p['prices'][$k], 'stock' => $p['stocks'][$k]];
        }
    }
    unset($p);
    return ['page_id' => (int) $page->ID, 'products' => $products];
}
function lrc_preflight() {
    lrc_require(class_exists('WC_Product_Variable') && class_exists('WC_Product_Variation') && class_exists('WC_Product_Attribute') && function_exists('wc_get_held_stock_quantity'), 'WooCommerce или API резервирования остатков недоступны.');
    lrc_require(get_woocommerce_currency() === 'RUB', 'Валюта магазина отличается от RUB.');
    lrc_require(get_option('woocommerce_manage_stock') === 'yes', 'Глобальный учёт остатков WooCommerce отключён. Настройки автоматически не меняем.');
    lrc_require(admin_url('admin-ajax.php') === LRC_BASE . '/wp-admin/admin-ajax.php' && strpos(wc_get_cart_url(), LRC_BASE . '/') === 0, 'Не подтверждены тестовые AJAX и корзина.');
    lrc_check_sources(); $mu = lrc_mu_dir(); lrc_payload();
    lrc_require(get_option(LRC_OPTION, false) === false && get_option(LRC_LOCK, false) === false, 'Найдены состояние предыдущей установки или блокировка. Повторный запуск запрещён.');
    lrc_require(!file_exists($mu . '/' . LRC_MODULE) && !is_link($mu . '/' . LRC_MODULE), 'Файл модуля уже существует.');
    lrc_require(is_dir($mu) ? is_writable($mu) : is_writable(WP_CONTENT_DIR), 'Нет прав записи в локальный каталог модулей.');
    $spec = lrc_spec();
    foreach ($spec['products'] as $p) {
        lrc_require(!wc_get_product_id_by_sku($p['sku']), 'SKU уже существует: ' . $p['sku']);
        foreach ($p['variations'] as $v) lrc_require(!wc_get_product_id_by_sku($v['sku']), 'SKU уже существует: ' . $v['sku']);
    }
    return $spec;
}
function lrc_save_state($state) {
    update_option(LRC_OPTION, $state, false);
    lrc_require(get_option(LRC_OPTION) === $state, 'Не удалось сохранить журнал установки.');
}
function lrc_attribute($name, $options, $position) {
    $a = new WC_Product_Attribute(); $a->set_id(0); $a->set_name($name); $a->set_options($options); $a->set_position($position); $a->set_visible(true); $a->set_variation(true); return $a;
}
function lrc_write_module() {
    $mu = lrc_mu_dir();
    if (!is_dir($mu)) lrc_require(wp_mkdir_p($mu), 'Не удалось создать каталог mu-plugins.');
    lrc_require(lrc_mu_dir() === $mu && realpath($mu) === $mu && is_writable($mu), 'Не подтверждён созданный каталог mu-plugins.');
    $target = $mu . '/' . LRC_MODULE;
    lrc_require(!file_exists($target) && !is_link($target), 'Модуль уже существует.');
    $payload = lrc_payload(); $temp = tempnam($mu, '.llr-');
    lrc_require(is_string($temp) && dirname($temp) === $mu, 'Не удалось создать локальный временный файл.');
    try {
        lrc_require(file_put_contents($temp, $payload, LOCK_EX) === strlen($payload) && hash_file('sha256', $temp) === LRC_MODULE_SHA, 'Ошибка записи/проверки модуля.');
        lrc_require(!file_exists($target) && !is_link($target) && rename($temp, $target), 'Не удалось опубликовать новый модуль.');
        lrc_require(hash_file('sha256', $target) === LRC_MODULE_SHA, 'Контрольное чтение модуля не прошло.');
    } finally { if (is_file($temp)) unlink($temp); }
}
function lrc_verify_variation($id, $parent, $spec) {
    $v = wc_get_product($id);
    lrc_require($v instanceof WC_Product_Variation && (int) $v->get_parent_id() === $parent && $v->get_sku() === $spec['sku'] && $v->get_meta('_lora_ready_pilot') === LRC_MARKER, 'Не прошла проверка идентичности вариации.');
    $a = $v->get_attributes();
    lrc_require(($a['llready_size'] ?? '') === $spec['size'] && ($a['llready_shade'] ?? '') === $spec['shade'], 'Не прошла проверка атрибутов вариации.');
    lrc_require($v->get_manage_stock() === true && (int) $v->get_stock_managed_by_id() === $id && (int) $v->get_stock_quantity() === $spec['stock'] && $v->get_backorders() === 'no' && $v->get_stock_status() === ($spec['stock'] > 0 ? 'instock' : 'outofstock'), 'Не прошла проверка остатка вариации.');
    lrc_require((float) $v->get_price() === (float) $spec['price'], 'Не прошла проверка цены вариации.');
}
function lrc_install() {
    $spec = lrc_preflight(); $token = wp_generate_uuid4();
    lrc_require(add_option(LRC_LOCK, $token, '', false), 'Другой запуск уже заблокировал установку.');
    $state = null; $created = [];
    try {
        // Recheck identity and collisions after acquiring the lock; do not call preflight which rejects our own lock.
        lrc_check_sources(); lrc_mu_dir(); lrc_payload();
        lrc_require(get_option(LRC_OPTION, false) === false && !file_exists(WPMU_PLUGIN_DIR . '/' . LRC_MODULE) && !is_link(WPMU_PLUGIN_DIR . '/' . LRC_MODULE), 'Состояние изменилось перед установкой.');
        $spec = lrc_spec();
        foreach ($spec['products'] as $p) {
            lrc_require(!wc_get_product_id_by_sku($p['sku']), 'Конфликт SKU: ' . $p['sku']);
            foreach ($p['variations'] as $v) lrc_require(!wc_get_product_id_by_sku($v['sku']), 'Конфликт SKU: ' . $v['sku']);
        }
        $state = ['task' => LRC_MARKER, 'status' => 'installing', 'page_id' => $spec['page_id'], 'products' => [], 'variations' => [], 'module_sha256' => LRC_MODULE_SHA, 'started_utc' => gmdate('c')];
        lrc_require(add_option(LRC_OPTION, $state, '', false), 'Не удалось создать журнал установки.');
        foreach ($spec['products'] as $p) {
            $product = new WC_Product_Variable();
            $product->set_name($p['name']); $product->set_sku($p['sku']); $product->set_status('draft'); $product->set_catalog_visibility('hidden');
            $product->set_description('Тестовый товар LORA-COMMERCE-01. Цена и остаток демонстрационные.');
            $product->set_manage_stock(false); $product->set_sold_individually(false); $product->set_virtual(false); $product->set_downloadable(false);
            $product->set_image_id($p['shades'][0]['photo']);
            $product->set_attributes([lrc_attribute('llready_shade', array_column($p['shades'], 'name'), 0), lrc_attribute('llready_size', $p['sizes'], 1)]);
            $product->update_meta_data('_lora_ready_pilot', LRC_MARKER); $product->update_meta_data('_lora_ready_material', $p['material']); $product->update_meta_data('_lora_ready_group', $p['group']);
            $id = (int) $product->save(); lrc_require($id > 0, 'Не удалось создать тестовый товар.');
            $created[] = $id; $state['products'][$p['material'] . '/' . $p['group']] = $id; lrc_save_state($state);
            foreach ($p['variations'] as $v) {
                $variation = new WC_Product_Variation(); $variation->set_parent_id($id); $variation->set_status('publish'); $variation->set_sku($v['sku']);
                $variation->set_attributes(['llready_shade' => $v['shade'], 'llready_size' => $v['size']]);
                $variation->set_regular_price($v['price']); $variation->set_price($v['price']); $variation->set_manage_stock(true); $variation->set_stock_quantity($v['stock']); $variation->set_backorders('no'); $variation->set_stock_status($v['stock'] > 0 ? 'instock' : 'outofstock');
                $variation->set_image_id($v['photo']); $variation->set_virtual(false); $variation->set_downloadable(false);
                $variation->update_meta_data('_lora_ready_pilot', LRC_MARKER);
                $vid = (int) $variation->save(); lrc_require($vid > 0, 'Не удалось создать вариацию.');
                $state['variations'][] = $vid; lrc_save_state($state); lrc_verify_variation($vid, $id, $v);
            }
            WC_Product_Variable::sync($id);
        }
        lrc_require(count($state['products']) === 2 && count($state['variations']) === 8, 'Число созданных товаров/вариаций неверно.');
        lrc_check_sources(); lrc_write_module();
        foreach ($created as $id) {
            $p = wc_get_product($id); $p->set_status('publish'); $p->save(); WC_Product_Variable::sync($id);
            $check = wc_get_product($id);
            lrc_require($check && $check->get_status() === 'publish' && $check->get_catalog_visibility() === 'hidden', 'Не прошла проверка публикации тестового товара.');
        }
        lrc_check_sources(); $state['status'] = 'installed'; $state['completed_utc'] = gmdate('c'); lrc_save_state($state);
        return $state;
    } catch (Throwable $e) {
        // Never delete products, orders or theme files. Keep the journal and hide only newly created pilot parents.
        if (is_array($state)) {
            foreach ($created as $id) {
                try { $p = wc_get_product($id); if ($p && $p->get_meta('_lora_ready_pilot') === LRC_MARKER) { $p->set_status('draft'); $p->save(); } } catch (Throwable $ignored) {}
            }
            $state['status'] = 'failed'; $state['error'] = 'Installation interrupted; manual review required.'; update_option(LRC_OPTION, $state, false);
        }
        throw $e;
    } finally { if (get_option(LRC_LOCK) === $token) delete_option(LRC_LOCK); }
}
$status = get_option(LRC_OPTION, false); $error = ''; $spec = null; $notice = ''; $ready = false;
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_admin_referer('lora_commerce_01_install');
        lrc_require(isset($_POST['lrc_action']) && $_POST['lrc_action'] === 'install', 'Неизвестная операция.');
        lrc_require(isset($_POST['baseline_confirmed']) && $_POST['baseline_confirmed'] === '1', 'Нет подтверждения допуска после исходного QA.');
        $status = lrc_install(); $notice = 'Установка завершена. Первичная проверка на сервере выполнена; комплексный QA ещё не проводился.';
    } elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); throw new RuntimeException('Недопустимый HTTP-метод.'); }
    if ($status === false) { $spec = lrc_preflight(); $ready = true; }
    else if (($status['status'] ?? '') === 'installed') {
        lrc_check_sources(); $module = lrc_mu_dir() . '/' . LRC_MODULE;
        lrc_require(is_file($module) && hash_file('sha256', $module) === LRC_MODULE_SHA, 'Установленный модуль не совпадает с пакетом.');
    }
} catch (Throwable $e) { $error = $e->getMessage(); $status = get_option(LRC_OPTION, false); }
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LORA-COMMERCE-01</title><style>body{font:16px/1.5 system-ui,sans-serif;background:#f4f3ef;color:#242424;margin:0}main{max-width:980px;margin:5vh auto;padding:2rem;background:white;border:1px solid #ddd}h1{font-size:2rem}table{border-collapse:collapse;width:100%;margin:1rem 0}td,th{border-bottom:1px solid #ddd;padding:.5rem;text-align:left}button{padding:.75rem 1rem;margin-top:1rem}code{overflow-wrap:anywhere}.error{color:#a11919}.ok{color:#196b35}</style></head><body><main>
<h1>LORA-COMMERCE-01</h1><p>Только тестовая площадка: <?= lrc_escape(LRC_BASE) ?>/. Цены и остатки — демонстрационные. Оплата и существующие товары не изменяются.</p>
<p><strong>STATE: <?= lrc_escape($error ? 'HOLD' : ($ready ? 'PREFLIGHT PASS / NOT INSTALLED' : strtoupper((string) ($status['status'] ?? 'UNKNOWN')))) ?></strong></p>
<?php if ($error): ?><p class="error"><?= lrc_escape($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="ok"><?= lrc_escape($notice) ?></p><?php endif; ?>
<?php if ($ready): ?><p>Пять исходников темы совпадают с принятой версией. Установка создаст два скрытых тестовых товара, восемь вариаций, журнал установки и один новый MU-плагин. Тема не переписывается.</p><table><thead><tr><th>SKU вариации</th><th>Оттенок</th><th>Размер</th><th>Цена, ₽</th><th>Остаток</th></tr></thead><tbody>
<?php foreach ($spec['products'] as $p) foreach ($p['variations'] as $v): ?><tr><?php foreach (['sku','shade','size','price','stock'] as $key): ?><td><?= lrc_escape($v[$key]) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
<form method="post" action="<?= lrc_escape(LRC_BASE . '/lora-commerce-01.php') ?>"><?php wp_nonce_field('lora_commerce_01_install'); ?><input type="hidden" name="lrc_action" value="install"><label><input type="checkbox" name="baseline_confirmed" value="1" required> ГА разрешил установку после исходного контрольного запуска QA.</label><br><button type="submit">Установить пилот готовых изделий</button></form>
<?php endif; ?>
<?php if (is_array($status)): ?><p>Товары: <?= lrc_escape(implode(', ', $status['products'] ?? [])) ?>. Вариации: <?= lrc_escape(implode(', ', $status['variations'] ?? [])) ?>.</p><?php endif; ?>
<p>SHA-256 модуля: <code><?= lrc_escape(LRC_MODULE_SHA) ?></code></p><p>Повторная установка запрещена. При HOLD ничего не удалять и не запускать повторно; передать сообщение Исполнителю. Установщик не создаёт заказов и не выполняет фактического отката. После приёмки удалить только временный установщик по отдельному указанию.</p>
</main></body></html>
