.PHONY: build-v1131 build-v1130 test-v1131 test-v1130 test clean

# Default
test: test-v1131

# Build
build-v1131:
	docker build -t segfault-test:v1131 --build-arg DDTRACE_VERSION=1.13.1 .

build-v1130:
	docker build -t segfault-test:v1130 --build-arg DDTRACE_VERSION=1.13.0 .

# Run tests
test-v1131: build-v1131
	docker run --rm segfault-test:v1131

test-v1130: build-v1130
	docker run --rm segfault-test:v1130

# Cleanup
clean:
	-docker rmi segfault-test:v1131 segfault-test:v1130 2>/dev/null
